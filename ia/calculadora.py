#!/usr/bin/env python3
"""Predice los consumos de una obra con el modelo entrenado.
Entrada (stdin, JSON): {"tipo":"losa|muro","luz":..,"ancho":..,"caseton_h":12,"huecos":18,"caras":0,"refuerzo":1}
Salida (stdout, JSON): {"fuente":"ia|formula", ...consumos}
Seguridad: si la obra está fuera del rango entrenado, o la predicción se aleja >25 % de la fórmula de ingeniería, se usa la fórmula."""
import json, os, sys
D = os.path.dirname(os.path.abspath(__file__)); sys.path.insert(0, D)
from formulas import consumos, DESP_MEDIO

def main():
    p = json.load(sys.stdin); tipo = p["tipo"]
    base = consumos(tipo, p)
    out = dict(base); out["fuente"] = "formula"
    try:
        import joblib, pandas as pd
        ruta = os.path.join(D, "modelo_cantidades.joblib")
        if not os.path.exists(ruta):
            import entrenar; entrenar.main()
        try:
            M = joblib.load(ruta)
        except Exception:                      # modelo guardado con otra versión de scikit-learn: se reentrena
            import entrenar; entrenar.main(); M = joblib.load(ruta)
        r = M["rango"]; luz, ancho = float(p["luz"]), float(p["ancho"]); area = luz * ancho
        if tipo == "losa" and not (r["luz"][0] <= luz <= r["luz"][1] and r["ancho"][0] <= ancho <= r["ancho"][1]) \
           or tipo == "muro" and not (r["area"][0] <= area <= r["area"][1]):
            raise ValueError("fuera de rango")
        fila = {"es_losa": 1 if tipo == "losa" else 0, "luz": luz, "ancho": ancho, "perim_area": 2 * (luz + ancho) / area,
                "caseton_h": int(p.get("caseton_h", 0)) if tipo == "losa" else 0, "huecos": int(p.get("huecos", 18)) if tipo == "muro" else 0,
                "caras": int(p.get("caras", 0)) if tipo == "muro" else 0, "refuerzo": int(p.get("refuerzo", 0))}
        pred = M["modelo"].predict(pd.DataFrame([fila])[M["feats"]])[0]
        ia = dict(zip(M["targets"], [float(x) * area for x in pred]))
        ok = True
        for k, v in ia.items():
            ref = base[k]
            if ref > 0 and abs(v - ref) / ref > 0.25: ok = False
        if ok:
            out = {k: max(0.0, v) for k, v in ia.items()}; out["fuente"] = "ia"
    except Exception as e:
        out["aviso"] = str(e)[:120]
    print(json.dumps(out))

if __name__ == "__main__":
    main()
