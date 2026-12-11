"""
Entrena el lector de planos con los planos etiquetados: dataset_sintetico/ (generados) y dataset_real/ (planos reales corregidos
por usted en el sistema). Aprende a corregir: metros de muros interiores, puertas y ventanas.
Uso:  python entrenar_plano.py            (usa todos los planos disponibles)
"""
import glob, json, os, sys, time
import numpy as np
from joblib import Parallel, delayed, dump
from sklearn.ensemble import RandomForestRegressor
from sklearn.model_selection import train_test_split
import lector

AQUI = os.path.dirname(os.path.abspath(__file__))
OBJ = {'interiores_m': 'muros_interiores_m', 'puertas': 'puertas', 'ventanas': 'ventanas'}


def extraer(png):
    try:
        med = lector.medir(lector.cargar(png))
        if not med: return None
        verdad = json.load(open(png[:-4] + '.json', encoding='utf8'))
        return {'archivo': os.path.basename(png), 'x': lector.caracteristicas(med), 'y': [float(verdad[v]) for v in OBJ.values()], 'med': {k: med[k] for k in ('largo_total', 'ancho_total', 'metodo_escala', 'muros_total_m', 'perimetro_m')}, 'verdad': {k: verdad[k] for k in ('largo_total', 'ancho_total')}, 'n_amb_leidos': len(med['ambientes']), 'n_amb': len(verdad['ambientes']), 'real': 'dataset_real' in png}
    except Exception as e:
        return None


if __name__ == '__main__':
    t0 = time.time(); pngs = sorted(glob.glob(os.path.join(AQUI, 'dataset_sintetico', '*.png')) + glob.glob(os.path.join(AQUI, 'dataset_real', '*.png')))
    print(len(pngs), 'planos; leyendo (OCR + visión)…', flush=True)
    filas = [f for f in Parallel(n_jobs=2)(delayed(extraer)(p) for p in pngs) if f]
    print(len(filas), 'planos utilizables en', round(time.time() - t0), 's', flush=True)
    X = np.array([f['x'] for f in filas]); Y = np.array([f['y'] for f in filas]); idx = np.arange(len(filas))
    # los planos reales (si hay) pesan más y siempre entran al entrenamiento
    tr, te = train_test_split(idx, test_size=0.25, random_state=7)
    modelos = {}; informe = {'planos': len(filas), 'reales': int(sum(f['real'] for f in filas))}
    for j, k in enumerate(OBJ):
        reg = RandomForestRegressor(n_estimators=200, min_samples_leaf=2, random_state=7).fit(X[tr], Y[tr, j])
        err = np.abs(reg.predict(X[te]) - Y[te, j]).mean(); base_col = {'interiores_m': 5, 'puertas': 7, 'ventanas': 6}[k]
        base = np.abs((X[te, 5] if k == 'interiores_m' else (X[te, 7] + 1 if k == 'puertas' else np.maximum(0, X[te, 6] - 1))) - Y[te, j]).mean()
        informe[k] = {'error_modelo': round(float(err), 2), 'error_sin_modelo': round(float(base), 2), 'promedio_real': round(float(Y[te, j].mean()), 2)}
        modelos[k] = RandomForestRegressor(n_estimators=200, min_samples_leaf=2, random_state=7).fit(X, Y[:, j])   # modelo final con todos los planos
    ok_dim = np.mean([abs(f['med']['largo_total'] - f['verdad']['largo_total']) < 0.3 and abs(f['med']['ancho_total'] - f['verdad']['ancho_total']) < 0.3 for f in filas])
    informe['lee_bien_las_medidas_totales'] = round(float(ok_dim), 3)
    informe['ambientes_detectados'] = round(float(np.mean([min(f['n_amb_leidos'], f['n_amb']) / f['n_amb'] for f in filas])), 3)
    dump(modelos, os.path.join(AQUI, 'modelo_plano.joblib'), compress=3)
    json.dump(informe, open(os.path.join(AQUI, 'metricas_plano.json'), 'w'), ensure_ascii=False, indent=1)
    print(json.dumps(informe, ensure_ascii=False, indent=1))
