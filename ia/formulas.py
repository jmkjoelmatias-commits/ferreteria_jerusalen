"""Fórmulas de ingeniería usadas para (1) generar el dataset de entrenamiento y (2) validar al modelo.
Son ESTIMACIONES de obra gruesa; no reemplazan el cálculo de un ingeniero civil.
Constantes (misma tabla en app/obras.php):
  Losa alivianada: separación entre ejes de viguetas 0,52 m; casetón 1,00 x 0,40 m; capa de compresión 5 cm;
  volumen de hormigón = A x (0,05 + k), k = 0,025 (casetón 12 cm) o 0,030 (casetón 15 cm); 7 bolsas de cemento de 50 kg por m3;
  malla de repartición cada 25 cm en ambas direcciones (8 m de fierro por m2) + 2 barras perimetrales; clavos 0,10 kg/m2.
  Muro: ladrillo 6 huecos 24x12x18 -> 20 u/m2, mortero 0,018 m3/m2; 18 huecos 24x12x9 -> 40 u/m2, mortero 0,025 m3/m2;
  mortero 8 bolsas/m3; revoque 0,02 m3 por cara; refuerzo de amarre 0,9 m de fierro por m2.
"""
import math

DESP_MEDIO = 0.065
REF_FACTOR = {0: 1.00, 1: 1.15, 2: 1.30}
PIEZAS_M2 = {6: 20.0, 18: 40.0}
MORTERO_M3_M2 = {6: 0.018, 18: 0.025}

def geometria_losa(luz, ancho):
    """Devuelve (n_viguetas_por_tramo_linea, tramos, luz_tramo, casetones)."""
    corto, largo = sorted([luz, ancho])
    tramos = max(1, math.ceil(corto / 5.0))
    luz_tramo = corto / tramos
    n_v = int(largo // 0.52) + 1
    casetones = (n_v - 1) * math.ceil(corto)
    return n_v, tramos, luz_tramo, casetones

def consumos(tipo, p, desp=DESP_MEDIO, ruido=1.0):
    """tipo 'losa' o 'muro'. p: dict con luz, ancho (largo/alto en muro), caseton_h, huecos, caras, refuerzo."""
    ref = REF_FACTOR[int(p.get("refuerzo", 0))]
    if tipo == "losa":
        a, b = float(p["luz"]), float(p["ancho"]); A = a * b
        k = 0.030 if int(p.get("caseton_h", 12)) == 15 else 0.025
        cem = A * (0.05 + k) * 7.0
        fie = (A * 8.0 + 2.0 * 2 * (a + b)) * ref
        ala = fie * 0.5 * 0.02
        cla = A * 0.10
        lad = 0.0
    else:
        L, H = float(p["luz"]), float(p["ancho"]); A = L * H
        h = int(p.get("huecos", 18)); caras = int(p.get("caras", 0))
        lad = A * PIEZAS_M2[h]
        cem = A * (MORTERO_M3_M2[h] * 8.0 + caras * 0.02 * 8.0)
        fie = A * 0.9 * ref
        ala = fie * 0.5 * 0.02
        cla = A * 0.02
    f = (1.0 + desp) * ruido
    return {"cemento_bolsas": cem * f, "fierro_m": fie * f, "alambre_kg": ala * f, "clavos_kg": cla * f, "ladrillos": lad * f}
