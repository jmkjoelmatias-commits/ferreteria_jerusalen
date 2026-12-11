#!/usr/bin/env python3
"""Entrena el modelo de cantidades (Scikit-Learn RandomForest multisalida) con dataset_obras.csv (+ dataset_real.csv si existe)."""
import json, os, sys, time
import numpy as np, pandas as pd, joblib
from sklearn.ensemble import RandomForestRegressor
from sklearn.model_selection import train_test_split
from sklearn.metrics import r2_score, mean_absolute_percentage_error

D = os.path.dirname(os.path.abspath(__file__))
FEATS = ["es_losa", "luz", "ancho", "perim_area", "caseton_h", "huecos", "caras", "refuerzo"]
TARGETS = ["cemento_bolsas", "fierro_m", "alambre_kg", "clavos_kg", "ladrillos"]

def cargar():
    dfs = [pd.read_csv(os.path.join(D, "dataset_obras.csv"))]
    real = os.path.join(D, "dataset_real.csv")
    if os.path.exists(real): dfs.append(pd.read_csv(real))
    df = pd.concat(dfs, ignore_index=True)
    df["es_losa"] = (df["tipo"] == "losa").astype(int)
    df["perim_area"] = df["perimetro"] / df["area"]
    return df

def main():
    t0 = time.time(); df = cargar()
    X = df[FEATS]
    Y = df[TARGETS].div(df["area"], axis=0)          # el modelo aprende la TASA por m2 y luego se multiplica por el área
    Xtr, Xte, Ytr, Yte = train_test_split(X, Y, test_size=0.2, random_state=1)
    m = RandomForestRegressor(n_estimators=80, min_samples_leaf=4, random_state=0, n_jobs=-1).fit(Xtr, Ytr)
    P = m.predict(Xte); Yte = Yte.mul(df.loc[Yte.index, "area"], axis=0); P = P * df.loc[Yte.index, "area"].values[:, None]
    met = {"filas": int(len(df)), "entrenamiento": int(len(Xtr)), "prueba": int(len(Xte)), "segundos": round(time.time() - t0, 1),
           "r2": {}, "error_pct": {}}
    for i, t in enumerate(TARGETS):
        mask = Yte[t].values > 0
        met["r2"][t] = round(float(r2_score(Yte[t], P[:, i])), 4)
        met["error_pct"][t] = round(float(mean_absolute_percentage_error(Yte[t].values[mask], P[mask, i])) * 100, 2) if mask.any() else 0.0
    # modelo final con todos los datos
    m = RandomForestRegressor(n_estimators=80, min_samples_leaf=4, random_state=0, n_jobs=-1).fit(X, Y)
    rango = {"luz": [float(df.luz.min()), float(df.luz.max())], "ancho": [float(df.ancho.min()), float(df.ancho.max())], "area": [float(df.area.min()), float(df.area.max())]}
    joblib.dump({"modelo": m, "feats": FEATS, "targets": TARGETS, "rango": rango}, os.path.join(D, "modelo_cantidades.joblib"), compress=3)
    met["entrenado"] = time.strftime("%Y-%m-%d %H:%M:%S")
    json.dump(met, open(os.path.join(D, "metricas.json"), "w"), indent=1)
    print(json.dumps(met, indent=1))

if __name__ == "__main__":
    main()
