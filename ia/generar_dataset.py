#!/usr/bin/env python3
"""Genera el dataset de entrenamiento (SIMULADO a partir de fórmulas de obra + variación realista).
Cada fila es una obra. Cuando la ferretería acumule ventas reales, agréguelas a dataset_real.csv (mismas columnas)
y reentrene desde SuperAdmin > Sistema."""
import csv, random, math, os
from formulas import consumos

random.seed(42)
COLS = ["tipo", "luz", "ancho", "area", "perimetro", "caseton_h", "huecos", "caras", "refuerzo",
        "cemento_bolsas", "fierro_m", "alambre_kg", "clavos_kg", "ladrillos"]
rows = []
for _ in range(3500):                                   # losas
    luz = round(random.uniform(2.0, 8.0), 1); ancho = round(random.uniform(2.0, 15.0), 1)
    p = {"luz": luz, "ancho": ancho, "caseton_h": random.choice([12, 15]), "refuerzo": random.choice([0, 1, 2])}
    c = consumos("losa", p, desp=random.uniform(0.03, 0.10), ruido=random.gauss(1.0, 0.04))
    rows.append(["losa", luz, ancho, round(luz * ancho, 2), round(2 * (luz + ancho), 2), p["caseton_h"], 0, 0, p["refuerzo"]] + [round(c[k], 2) for k in COLS[9:]])
for _ in range(3500):                                   # muros
    L = round(random.uniform(1.5, 40.0), 1); H = round(random.uniform(1.0, 4.0), 1)
    p = {"luz": L, "ancho": H, "huecos": random.choice([6, 18]), "caras": random.choice([0, 1, 2]), "refuerzo": random.choice([0, 1, 2])}
    c = consumos("muro", p, desp=random.uniform(0.03, 0.10), ruido=random.gauss(1.0, 0.04))
    rows.append(["muro", L, H, round(L * H, 2), round(2 * (L + H), 2), 0, p["huecos"], p["caras"], p["refuerzo"]] + [round(c[k], 2) for k in COLS[9:]])
random.shuffle(rows)
out = os.path.join(os.path.dirname(os.path.abspath(__file__)), "dataset_obras.csv")
with open(out, "w", newline="", encoding="utf-8") as f:
    w = csv.writer(f); w.writerow(COLS); w.writerows(rows)
print(f"{len(rows)} obras simuladas -> {out}")
