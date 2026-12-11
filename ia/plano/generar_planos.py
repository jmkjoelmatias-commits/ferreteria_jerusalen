"""Genera planos de planta SINTÉTICOS con su respuesta correcta (para entrenar el lector). Uso: python generar_planos.py [cantidad]"""
import json, os, random, sys
from PIL import Image, ImageDraw, ImageFont

AQUI = os.path.dirname(os.path.abspath(__file__)); SAL = os.path.join(AQUI, 'dataset_sintetico')
NOMBRES = ['Dormitorio', 'Dormitorio', 'Baño', 'Cocina', 'Living', 'Comedor', 'Estudio', 'Lavandería', 'Hall', 'Garaje']
FUENTES = ['/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf', '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf']


def fuente(n):
    for f in FUENTES:
        if os.path.exists(f): return ImageFont.truetype(f, n)
    return ImageFont.load_default()


def partir(x, y, w, h, rnd, minimo=2.0, prof=0):
    """Partición recursiva (guillotina) del rectángulo en ambientes; medidas en múltiplos de 0.5 m."""
    if (w < 2 * minimo + 0.01 and h < 2 * minimo + 0.01) or (prof > 0 and rnd.random() < 0.25 + 0.12 * prof): return [(x, y, w, h)]
    horizontal = w >= h if rnd.random() < 0.7 else w < h
    if horizontal and w >= 2 * minimo:
        c = round(rnd.uniform(minimo, w - minimo) * 2) / 2; return partir(x, y, c, h, rnd, minimo, prof + 1) + partir(x + c, y, w - c, h, rnd, minimo, prof + 1)
    if h >= 2 * minimo:
        c = round(rnd.uniform(minimo, h - minimo) * 2) / 2; return partir(x, y, w, c, rnd, minimo, prof + 1) + partir(x, y + c, w, h - c, rnd, minimo, prof + 1)
    return [(x, y, w, h)]


def generar(i, rnd):
    L = rnd.choice([6, 7, 7.5, 8, 9, 10, 11, 12]); A = rnd.choice([5, 6, 6, 7, 8, 9]); esc = rnd.randint(42, 80); estilo = rnd.choice(['gris', 'gris', 'negro'])
    cuartos = partir(0, 0, L, A, rnd); rnd.shuffle(cuartos)
    margen = 90; W = int(L * esc + 2 * margen); H = int(A * esc + 2 * margen + 40)
    im = Image.new('RGB', (W, H), 'white'); d = ImageDraw.Draw(im); t = max(6, int(0.17 * esc)); ox, oy = margen, margen + 30
    P = lambda mx, my: (ox + mx * esc, oy + my * esc)
    # segmentos de muro: bordes de cada cuarto (sin duplicar)
    segs = {}
    for (x, y, w, h) in cuartos:
        for a, b in (((x, y), (x + w, y)), ((x, y + h), (x + w, y + h)), ((x, y), (x, y + h)), ((x + w, y), (x + w, y + h))):
            segs.setdefault((a, b), 0); segs[(a, b)] += 1
    # unir segmentos colineales y contar interiores/exteriores
    interior_m = 0.0; muros = []
    for (a, b), n in segs.items():
        ext = (a[0] == b[0] and a[0] in (0, L)) or (a[1] == b[1] and a[1] in (0, A))
        muros.append((a, b, ext))
    # evitar contar dos veces un muro compartido: se dibuja por cuarto, pero la longitud interior se calcula por unión de puntos
    inter = set()
    for (a, b, ext) in muros:
        if ext: continue
        if a[0] == b[0]:
            for k in range(int(a[1] * 2), int(b[1] * 2)): inter.add(('v', a[0], k))
        else:
            for k in range(int(a[0] * 2), int(b[0] * 2)): inter.add(('h', a[1], k))
    interior_m = len(inter) * 0.5
    aberturas = []; puertas = 0; ventanas = 0
    # una puerta en cada cuarto hacia un vecino (o el exterior para el primero)
    for idx, (x, y, w, h) in enumerate(cuartos):
        lados = []
        if x > 0: lados.append(('v', x, y, h)); 
        if y > 0: lados.append(('h', y, x, w))
        if x + w < L: lados.append(('v', x + w, y, h))
        if y + h < A: lados.append(('h', y + h, x, w))
        if lados and rnd.random() < 0.95:
            o, pos, ini, ln = rnd.choice(lados); c = ini + rnd.uniform(0.3, max(0.3, ln - 1.2)); aberturas.append((o, pos, c, 0.9, 'p')); puertas += 1
    ext_lados = []
    for (x, y, w, h) in cuartos:
        if y == 0: ext_lados.append(('h', 0, x, w))
        if y + h == A: ext_lados.append(('h', A, x, w))
        if x == 0: ext_lados.append(('v', 0, y, h))
        if x + w == L: ext_lados.append(('v', L, y, h))
    for o, pos, ini, ln in ext_lados:
        if ln >= 2.0 and rnd.random() < 0.75:
            c = ini + rnd.uniform(0.4, max(0.4, ln - 1.6)); aberturas.append((o, pos, c, 1.2, 'v')); ventanas += 1
    # puerta principal en el exterior
    o, pos, ini, ln = rnd.choice(ext_lados); c = ini + rnd.uniform(0.3, max(0.3, ln - 1.2)); aberturas.append((o, pos, c, 0.9, 'p')); puertas += 1
    # dibujar muros
    for (a, b, ext) in muros:
        (x1, y1), (x2, y2) = P(*a), P(*b)
        box = [min(x1, x2) - t / 2, min(y1, y2) - t / 2, max(x1, x2) + t / 2, max(y1, y2) + t / 2]
        if estilo == 'negro': d.rectangle(box, fill='black')
        else: d.rectangle(box, fill=(160, 160, 160), outline=(60, 60, 60), width=1)
    if estilo == 'gris':   # borde oscuro exterior de cada muro como en los planos reales
        for (a, b, ext) in muros:
            (x1, y1), (x2, y2) = P(*a), P(*b); d.line([(x1, y1), (x2, y2)], fill=(60, 60, 60), width=1)
    for (o, pos, c, ln, tipo) in aberturas:
        if o == 'h': (x1, y1), (x2, y2) = P(c, pos), P(c + ln, pos); d.rectangle([x1, y1 - t, x2, y1 + t], fill='white')
        else: (x1, y1), (x2, y2) = P(pos, c), P(pos, c + ln); d.rectangle([x1 - t, y1, x1 + t, y2], fill='white')
        if tipo == 'p': r = int(ln * esc); d.arc([x1 - r if o == 'v' else x1 - r, y1 - r, x1 + r, y1 + r], 270, 360, fill=(60, 60, 60), width=1)
        else:
            if o == 'h': d.line([(x1, y1 - 2), (x2, y1 - 2)], fill=(60, 60, 60)); d.line([(x1, y1 + 2), (x2, y1 + 2)], fill=(60, 60, 60))
            else: d.line([(x1 - 2, y1), (x1 - 2, y2)], fill=(60, 60, 60)); d.line([(x1 + 2, y1), (x1 + 2, y2)], fill=(60, 60, 60))
    # textos
    f = fuente(max(11, int(esc * 0.26))); fs = fuente(max(10, int(esc * 0.2))); amb = []; nombres = NOMBRES[:]; rnd.shuffle(nombres)
    mdim = lambda v: ('%g' % v)
    for k, (x, y, w, h) in enumerate(cuartos):
        nom = nombres[k % len(nombres)] if k >= 2 else ('Dormitorio' if k == 0 else 'Baño')
        cx, cy = P(x + w / 2, y + h / 2); d.text((cx, cy - 8), nom, fill='black', font=f, anchor='mm'); d.text((cx, cy + 12), f'{mdim(max(w, h))}X{mdim(min(w, h))}', fill='black', font=fs, anchor='mm')
        amb.append({'nombre': nom, 'largo': max(w, h), 'ancho': min(w, h), 'techado': True})
    con_cotas = rnd.random() < 0.9
    if con_cotas:   # cotas arriba y a la izquierda, como "3 mts"
        xs = sorted({r[0] for r in cuartos if r[1] == 0} | {L}); ys = sorted({r[1] for r in cuartos if r[0] == 0} | {A})
        for a, b in zip(xs, xs[1:]): c = P((a + b) / 2, 0); d.text((c[0], oy - t - 28), f'{mdim(b - a)} mts', fill='black', font=fs, anchor='mm'); d.line([P(a, 0)[0], oy - t - 14, P(b, 0)[0], oy - t - 14], fill=(60, 60, 60))
        for a, b in zip(ys, ys[1:]): c = P(0, (a + b) / 2); d.text((ox - t - 34, c[1]), f'{mdim(b - a)} mts', fill='black', font=fs, anchor='mm')
    d.rectangle([8, 6, 8 + 14 * 17, 28], outline=(60, 60, 60)); d.text((14, 8), f'Casa: {mdim(L)}x{mdim(A)}  {mdim(L * A)} m²', fill='black', font=fs)
    nombre = f'plano_{i:04d}'; im.save(os.path.join(SAL, nombre + '.png'))
    verdad = {'ambientes': amb, 'largo_total': L, 'ancho_total': A, 'muros_interiores_m': interior_m, 'puertas': puertas, 'ventanas': ventanas, 'con_cotas': con_cotas}
    json.dump(verdad, open(os.path.join(SAL, nombre + '.json'), 'w'), ensure_ascii=False)
    return nombre


if __name__ == '__main__':
    n = int(sys.argv[1]) if len(sys.argv) > 1 else 240; os.makedirs(SAL, exist_ok=True); rnd = random.Random(2026)
    for i in range(n): generar(i, rnd)
    print(n, 'planos en', SAL)
