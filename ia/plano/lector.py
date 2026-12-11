"""
Lector de planos PROPIO (sin servicios externos): visión por computadora + OCR local (Tesseract) + modelo entrenado.
 - Detecta muros (trazos gruesos), aberturas (puertas/ventanas), ambientes (regiones cerradas) y el cartel de medidas.
 - Calcula la escala con las cotas escritas ("3 mts", "6x9", "54 m²"); si no hay cotas, la estima por el espesor del muro.
 - Un modelo entrenado (modelo_plano.joblib) corrige las cuentas de puertas, ventanas y muros interiores.
Uso:  python lector.py imagen.png   ->  JSON en la salida estándar
"""
import json, os, re, shutil, sys
import cv2, numpy as np
from skimage.morphology import skeletonize

AQUI = os.path.dirname(os.path.abspath(__file__))
SIN_TECHO = ('terraza', 'patio', 'jardin', 'jardín', 'balcon', 'balcón', 'garaje', 'cochera', 'parqueo')
NOMBRES = ('dormitorio', 'habitacion', 'habitación', 'cuarto', 'baño', 'bano', 'cocina', 'living', 'sala', 'comedor', 'terraza', 'patio', 'garaje', 'cochera',
           'lavanderia', 'lavandería', 'hall', 'pasillo', 'estudio', 'oficina', 'deposito', 'depósito', 'jardin', 'jardín', 'balcon', 'balcón', 'dormitorio', 'suite', 'tienda', 'local')
NUM = r'(\d+(?:[.,]\d+)?)'


def _f(s): return float(s.replace(',', '.'))


def cargar(ruta):
    im = cv2.imread(ruta)
    if im is None: raise ValueError('No se pudo abrir la imagen')
    h, w = im.shape[:2]
    if max(h, w) < 900: f = 900 / max(h, w); im = cv2.resize(im, None, fx=f, fy=f, interpolation=cv2.INTER_CUBIC)
    elif max(h, w) > 2400: f = 2400 / max(h, w); im = cv2.resize(im, None, fx=f, fy=f, interpolation=cv2.INTER_AREA)
    return cv2.cvtColor(im, cv2.COLOR_BGR2GRAY)


def espesor_muro(g):
    """Espesor típico (px) de los trazos gruesos: los muros."""
    oscuro = (g < 200).astype(np.uint8)
    dt = cv2.distanceTransform(oscuro, cv2.DIST_L2, 3)
    sk = skeletonize(oscuro > 0)
    t = 2 * dt[sk]
    gruesos = t[t >= 4]
    if len(gruesos) < 30: return max(4.0, float(np.percentile(t, 95)) if len(t) else 6.0)
    return float(np.percentile(gruesos, 60))


def mascara_muros(g, espesor, tokens=()):
    g = g.copy()
    for o in tokens:   # el texto largo (títulos, nombres) no es muro; las cotas cortas no se tocan
        if len(o['t']) >= 4 and o['c'] >= 70 and re.search('[A-Za-zÁ-ú]{3}', o['t']):
            x, y, w, h = int(o['x']), int(o['y']), int(o['w']), int(o['h']); g[max(0, y):y + h, max(0, x):x + w] = 255
    oscuro = (g < 200).astype(np.uint8)
    k = max(3, int(round(espesor * 0.7)))
    m = cv2.morphologyEx(oscuro, cv2.MORPH_OPEN, cv2.getStructuringElement(cv2.MORPH_RECT, (k, k)))
    n, lab, st, _ = cv2.connectedComponentsWithStats(m, 8)
    if n <= 1: return np.zeros_like(m)
    largo_min = max(40, 6 * espesor)
    cand = [i for i in range(1, n) if max(st[i, 2], st[i, 3]) >= largo_min]
    if not cand: return np.zeros_like(m)
    # el edificio = el grupo de trazos más grande (los huecos de puertas/ventanas parten los muros); se descartan carteles y títulos
    mk = np.zeros_like(m)
    for i in cand: mk[lab == i] = 1
    puente = cv2.dilate(mk, cv2.getStructuringElement(cv2.MORPH_RECT, (int(7 * espesor) | 1, int(7 * espesor) | 1)))
    ng, lg, sg, _ = cv2.connectedComponentsWithStats(puente, 8)
    peso = {j: 0 for j in range(1, ng)}
    for i in cand:
        ys_, xs_ = np.where(lab == i); peso[lg[ys_[0], xs_[0]]] += st[i, 4]
    mejor = max(peso, key=peso.get)
    out = np.zeros_like(m)
    for i in cand:
        ys_, xs_ = np.where(lab == i)
        if lg[ys_[0], xs_[0]] == mejor: out[lab == i] = 1
    # separar el edificio de cualquier título o cuadro que quede apartado (bandas de filas y de columnas con vacíos)
    for eje in (1, 0):
        proy = out.sum(axis=eje); idx = np.where(proy > 0)[0]
        if len(idx) == 0: break
        bandas, ini, prev = [], idx[0], idx[0]
        for v in idx[1:]:
            if v - prev > 3 * espesor: bandas.append((ini, prev)); ini = v
            prev = v
        bandas.append((ini, prev))
        mb = max(bandas, key=lambda b: proy[b[0]:b[1] + 1].sum())
        if eje == 1: out[:mb[0], :] = 0; out[mb[1] + 1:, :] = 0
        else: out[:, :mb[0]] = 0; out[:, mb[1] + 1:] = 0
    return out


def _configurar_tesseract(pytesseract):
    """Configura la ruta de Tesseract y la carpeta tessdata local si faltan en el entorno."""
    if os.environ.get('FJ_TESSERACT'):
        pytesseract.pytesseract.tesseract_cmd = os.environ['FJ_TESSERACT']
    elif not shutil.which('tesseract'):
        for ruta in (r'C:\Program Files\Tesseract-OCR\tesseract.exe', r'C:\Program Files (x86)\Tesseract-OCR\tesseract.exe'):
            if os.path.isfile(ruta):
                pytesseract.pytesseract.tesseract_cmd = ruta
                break
    tess_local = os.path.join(AQUI, 'tessdata')
    if not os.environ.get('TESSDATA_PREFIX') and os.path.isdir(tess_local):
        os.environ['TESSDATA_PREFIX'] = tess_local


def ocr(g):
    import pytesseract
    _configurar_tesseract(pytesseract)
    out = []
    for esc, psm in ((2.5, 11), (2.0, 6)):
        g2 = cv2.resize(g, None, fx=esc, fy=esc, interpolation=cv2.INTER_CUBIC)
        try: d = pytesseract.image_to_data(g2, lang='spa+eng' if _tiene_spa() else 'eng', config=f'--psm {psm}', output_type=pytesseract.Output.DICT)
        except Exception: continue
        for i, t in enumerate(d['text']):
            t = t.strip()
            if t and float(d['conf'][i]) > 35: out.append({'t': t, 'x': d['left'][i] / esc, 'y': d['top'][i] / esc, 'w': d['width'][i] / esc, 'h': d['height'][i] / esc, 'c': float(d['conf'][i])})
    # quitar duplicados de los dos pasos
    uniq = []
    for o in sorted(out, key=lambda o: -o['c']):
        if not any(o['t'].lower() == u['t'].lower() and abs(o['x'] - u['x']) < 8 and abs(o['y'] - u['y']) < 8 for u in uniq): uniq.append(o)
    return uniq


_SPA = None
def _tiene_spa():
    global _SPA
    if _SPA is None:
        try:
            import pytesseract; _SPA = 'spa' in pytesseract.get_languages()
        except Exception: _SPA = False
    return _SPA


def leer_cotas(tokens):
    """Números seguidos de 'm/mts' (cotas), dimensiones 'AxB' y área 'N m²'."""
    cotas, dims, area = [], [], None
    ts = sorted(tokens, key=lambda o: (round(o['y'] / 6), o['x']))
    for i, o in enumerate(ts):
        t = o['t'].replace('×', 'x').replace('X', 'x')
        m = re.fullmatch(NUM + r'\s*x\s*' + NUM, t)
        if m: dims.append({'a': _f(m.group(1)), 'b': _f(m.group(2)), 'x': o['x'] + o['w'] / 2, 'y': o['y'] + o['h'] / 2}); continue
        m = re.fullmatch(NUM + r'\s*(?:m|mt|mts|mt?s?\.?)', t.lower())
        if m: cotas.append({'v': _f(m.group(1)), 'x': o['x'] + o['w'] / 2, 'y': o['y'] + o['h'] / 2}); continue
        if re.fullmatch(NUM, t):
            vecino = next((p for p in ts if p is not o and abs((p['y'] + p['h'] / 2) - (o['y'] + o['h'] / 2)) < 8 and 0 <= p['x'] - (o['x'] + o['w']) < 22 and re.fullmatch(r'm(?:ts?|t)?\.?', p['t'].lower())), None)
            if vecino and 0.3 <= _f(t) <= 60: cotas.append({'v': _f(t), 'x': o['x'] + (vecino['x'] + vecino['w'] - o['x']) / 2, 'y': o['y'] + o['h'] / 2})
        m = re.fullmatch(NUM + r'\s*m[²2?]?', t.lower())
        if m and '²' in t or (m and t.lower().endswith(('m2', 'm?', 'm²'))): area = area or _f(m.group(1))
    return cotas, dims, area


def total_por_cotas(cotas):
    """Suma de las cotas de una misma fila (largo) y de una misma columna (ancho)."""
    def agrupar(clave, otra):
        grupos = []
        for c in sorted(cotas, key=lambda c: c[clave]):
            for g_ in grupos:
                if abs(g_[0] - c[clave]) < 14: g_[1].append(c); break
            else: grupos.append([c[clave], [c]])
        return [(sum(c['v'] for c in g_[1]), len(g_[1])) for g_ in grupos if len(g_[1]) >= 2]
    filas = agrupar('y', 'x'); cols = agrupar('x', 'y')
    L = max([s for s, n in filas], default=None); A = max([s for s, n in cols], default=None)
    return L, A


def aberturas(muros, esc_px_m, espesor):
    """Huecos en los muros (puertas y ventanas): cierre morfológico menos el muro original."""
    gap = int(1.6 * esc_px_m)
    kh = cv2.getStructuringElement(cv2.MORPH_RECT, (gap, 1)); kv = cv2.getStructuringElement(cv2.MORPH_RECT, (1, gap))
    cerrado = cv2.bitwise_or(cv2.morphologyEx(muros, cv2.MORPH_CLOSE, kh), cv2.morphologyEx(muros, cv2.MORPH_CLOSE, kv))
    huecos = cv2.subtract(cerrado, muros)
    huecos = cv2.morphologyEx(huecos, cv2.MORPH_OPEN, np.ones((2, 2), np.uint8))
    n, lab, st, _ = cv2.connectedComponentsWithStats(huecos, 8)
    ys, xs = np.where(muros > 0); x0, x1, y0, y1 = xs.min(), xs.max(), ys.min(), ys.max(); marg = espesor * 2.2
    ext = inte = 0
    for i in range(1, n):
        x, y, w, h = st[i, :4]; largo = max(w, h) / esc_px_m
        if largo < 0.45 or largo > 1.7 or min(w, h) > espesor * 2.2: continue
        cx, cy = x + w / 2, y + h / 2
        if min(abs(cx - x0), abs(cx - x1), abs(cy - y0), abs(cy - y1)) <= marg: ext += 1
        else: inte += 1
    return ext, inte


def ambientes(muros, esc_px_m, tokens, dims, espesor):
    ys, xs = np.where(muros > 0); x0, x1, y0, y1 = xs.min(), xs.max(), ys.min(), ys.max()
    cerrado = muros.copy(); gap = int(1.3 * esc_px_m)
    cerrado = cv2.bitwise_or(cv2.morphologyEx(cerrado, cv2.MORPH_CLOSE, cv2.getStructuringElement(cv2.MORPH_RECT, (gap, 1))), cv2.morphologyEx(cerrado, cv2.MORPH_CLOSE, cv2.getStructuringElement(cv2.MORPH_RECT, (1, gap))))
    cerrado[y0:y0 + 2, x0:x1 + 1] = 1; cerrado[y1 - 1:y1 + 1, x0:x1 + 1] = 1; cerrado[y0:y1 + 1, x0:x0 + 2] = 1; cerrado[y0:y1 + 1, x1 - 1:x1 + 1] = 1
    libre = (1 - cerrado).astype(np.uint8); libre[:y0, :] = 0; libre[y1 + 1:, :] = 0; libre[:, :x0] = 0; libre[:, x1 + 1:] = 0
    n, lab, st, cen = cv2.connectedComponentsWithStats(libre, 4)
    rooms = []
    for i in range(1, n):
        x, y, w, h, a = st[i]
        am = a / esc_px_m ** 2
        if am < 1.5 or w < esc_px_m * 0.9 or h < esc_px_m * 0.9: continue
        nombre = ''
        for o in tokens:
            cx, cy = int(o['x'] + o['w'] / 2), int(o['y'] + o['h'] / 2)
            if 0 <= cy < lab.shape[0] and 0 <= cx < lab.shape[1] and lab[cy, cx] == i and o['t'].lower().strip(':.') in NOMBRES: nombre = o['t'].strip(':.').capitalize(); break
        largo, ancho = max(w, h) / esc_px_m, min(w, h) / esc_px_m
        # dimensiones escritas "3x3" dentro de la región: se prefieren
        for d in dims:
            cx, cy = int(d['x']), int(d['y'])
            if 0 <= cy < lab.shape[0] and 0 <= cx < lab.shape[1] and lab[cy, cx] == i: largo, ancho = max(d['a'], d['b']), min(d['a'], d['b']); break
        rooms.append({'nombre': nombre or 'Ambiente', 'largo': round(largo, 2), 'ancho': round(ancho, 2), 'area': round(am, 2), 'techado': not any(p in nombre.lower() for p in SIN_TECHO)})
    return rooms


def medir(g, tokens=None):
    """Mide el plano. Devuelve un dict con todo lo medido (y las características para el modelo entrenado)."""
    tokens = ocr(g) if tokens is None else tokens
    esp = espesor_muro(g); muros = mascara_muros(g, esp, tokens)
    if muros.sum() == 0: return None
    ys, xs = np.where(muros > 0); bw, bh = int(xs.max() - xs.min()), int(ys.max() - ys.min())
    cotas, dims, area_t = leer_cotas(tokens)
    L, A = total_por_cotas(cotas)
    titulo = next((d for d in dims if d['y'] < ys.min() - esp), None)       # "6x9" sobre el edificio
    if (not L or not A) and titulo: L, A = max(titulo['a'], titulo['b']), min(titulo['a'], titulo['b'])
    if not L and not A and area_t and bw and bh: s = (area_t / (bw * bh / max(bw, bh) / min(bw, bh) * 1.0)); L = None
    escala = None; metodo = 'cotas'
    if L and A:
        px_largo, px_ancho = max(bw, bh), min(bw, bh); escala = (px_largo / max(L, A) + px_ancho / min(L, A)) / 2; Lm, Am = max(L, A), min(L, A)
        if abs(px_largo / max(L, A) - px_ancho / min(L, A)) / escala > 0.18: escala = max(px_largo / max(L, A), px_ancho / min(L, A)) if False else escala
    if not escala:
        escala = esp / 0.18; metodo = 'espesor del muro'; Lm, Am = max(bw, bh) / escala, min(bw, bh) / escala
    gap = int(1.6 * escala)
    cerrado = cv2.bitwise_or(cv2.morphologyEx(muros, cv2.MORPH_CLOSE, cv2.getStructuringElement(cv2.MORPH_RECT, (gap, 1))), cv2.morphologyEx(muros, cv2.MORPH_CLOSE, cv2.getStructuringElement(cv2.MORPH_RECT, (1, gap))))
    sk = skeletonize(cerrado > 0); total_m = float(sk.sum()) / escala   # con los huecos de puertas/ventanas rellenos
    perim = 2 * (Lm + Am); ext_ab, int_ab = aberturas(muros, escala, esp)
    amb = ambientes(muros, escala, tokens, dims, esp)
    return {'escala_px_m': escala, 'metodo_escala': metodo, 'largo_total': round(float(Lm), 2), 'ancho_total': round(float(Am), 2), 'muros_total_m': round(total_m, 2), 'perimetro_m': round(perim, 2),
            'aberturas_ext': ext_ab, 'aberturas_int': int_ab, 'ambientes': amb, 'n_cotas': len(cotas), 'espesor_px': esp}


def caracteristicas(med):
    a = med['ambientes']
    return [med['largo_total'], med['ancho_total'], med['largo_total'] * med['ancho_total'], med['muros_total_m'], med['perimetro_m'], max(0.0, med['muros_total_m'] - med['perimetro_m']),
            med['aberturas_ext'], med['aberturas_int'], len(a), sum(r['area'] for r in a), med['espesor_px'] / med['escala_px_m']]


def modelo():
    p = os.path.join(AQUI, 'modelo_plano.joblib')
    if os.path.exists(p):
        try:
            import joblib; return joblib.load(p)
        except Exception: return None
    return None


def leer(ruta):
    g = cargar(ruta); med = medir(g)
    if not med: return {'error': 'No se detectaron muros en la imagen. Suba una foto del plano de planta.'}
    X = np.array([caracteristicas(med)]); mdl = modelo(); correg = {}
    if mdl:
        for k, reg in mdl.items(): correg[k] = float(reg.predict(X)[0])
    interior = correg.get('interiores_m', max(0.0, med['muros_total_m'] - med['perimetro_m']))
    puertas = int(round(correg.get('puertas', med['aberturas_int'] + 1))); ventanas = int(round(correg.get('ventanas', max(0, med['aberturas_ext'] - 1))))
    amb = [{'nombre': r['nombre'], 'largo': r['largo'], 'ancho': r['ancho'], 'techado': r['techado']} for r in med['ambientes']]
    nota = 'Leído con el lector propio; escala por ' + med['metodo_escala'] + ('' if med['metodo_escala'] == 'cotas' else ' (sin cotas: medidas aproximadas)') + '.'
    return {'ambientes': amb, 'largo_total': med['largo_total'], 'ancho_total': med['ancho_total'], 'muros_interiores_m': round(max(0.0, interior), 1), 'puertas': max(0, puertas), 'ventanas': max(0, ventanas), 'notas': nota}


if __name__ == '__main__':
    if hasattr(sys.stdout, 'reconfigure'): sys.stdout.reconfigure(encoding='utf-8')
    try: print(json.dumps(leer(sys.argv[1]), ensure_ascii=False))
    except Exception as e: print(json.dumps({'error': str(e)}, ensure_ascii=False))
