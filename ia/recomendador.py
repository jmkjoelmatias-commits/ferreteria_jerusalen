#!/usr/bin/env python3
"""Motor de recomendación de materiales (Scikit-Learn).

Uso:  python recomendador.py modelo.json "1,5,9" 4
Lee el catálogo exportado por el sistema (modelo.json), calcula la similitud de coseno
entre los materiales (TF-IDF de categoría + etiquetas de compatibilidad), refuerza el
puntaje con las asociaciones de compra históricas y devuelve en JSON los N mejores
materiales con stock que NO están ya en la cotización.
"""
import json, sys
from collections import defaultdict

def main():
    modelo = json.load(open(sys.argv[1], encoding="utf-8"))
    en_cot = [int(x) for x in sys.argv[2].split(",") if x.strip()]
    top_n = int(sys.argv[3]) if len(sys.argv) > 3 else 4
    mats = modelo["materiales"]
    ids = [m["id"] for m in mats]
    docs = [f'{m["categoria"]} {m["etiquetas"]}'.lower() for m in mats]

    from sklearn.feature_extraction.text import TfidfVectorizer
    from sklearn.metrics.pairwise import cosine_similarity
    sim = cosine_similarity(TfidfVectorizer().fit_transform(docs))

    asoc = defaultdict(float)
    for a, b, n in modelo.get("asociaciones", []):
        asoc[(a, b)] += n; asoc[(b, a)] += n
    mx = max(asoc.values(), default=0) or 1
    conteo = {int(k): v for k, v in modelo.get("conteos", {}).items()}
    n_cot = modelo.get("n_cotizaciones", 0)
    w_hist = min(0.6, n_cot / 150.0)          # cuanto más historial real, más peso tienen las ventas pasadas

    idx = {i: k for k, i in enumerate(ids)}
    base = [idx[i] for i in en_cot if i in idx]
    cat = {m["id"]: m["categoria"] for m in mats}
    cats_cot = {cat[i] for i in en_cot if i in cat}   # se recomiendan COMPLEMENTOS (otras categorías)
    puntajes = []
    for k, m in enumerate(mats):
        if m["id"] in en_cot or m["stock"] <= 0 or not base or m["categoria"] in cats_cot:
            continue
        cos = sum(sim[b][k] for b in base) / len(base)
        hist = sum(asoc.get((i, m["id"]), 0) for i in en_cot) / mx / max(len(en_cot), 1)
        # confianza: de las cotizaciones que incluyen el material del carrito, ¿qué fracción incluye también a este?
        con, conf = None, 0.0
        for i in en_cot:
            c = asoc.get((i, m["id"]), 0) / conteo[i] if conteo.get(i) else 0.0
            if c > conf: con, conf = i, c
        puntajes.append({"id": m["id"], "score": round(float((1 - w_hist) * cos + w_hist * hist), 4),
                         "con": con if conf >= 0.2 else None, "conf": round(conf * 100) if conf >= 0.2 else None})
    # Evita recomendar solo variantes de la misma categoría: máx. 2 por categoría
    puntajes.sort(key=lambda x: -x["score"])
    out, usados = [], defaultdict(int)
    for p in puntajes:
        if usados[cat[p["id"]]] >= 2 or p["score"] <= 0:
            continue
        usados[cat[p["id"]]] += 1; out.append(p)
        if len(out) >= top_n: break
    print(json.dumps(out))

if __name__ == "__main__":
    main()
