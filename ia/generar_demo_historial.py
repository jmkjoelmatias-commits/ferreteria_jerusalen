#!/usr/bin/env python3
"""Genera database/seed_demo_historial.sql: ~120 cotizaciones confirmadas de DEMOSTRACIÓN (últimos 6 meses)
para que el motor de IA tenga historial desde el primer día. Reemplácelas por ventas reales cuando existan."""
import random, math, json, os, datetime
from formulas import consumos, geometria_losa

random.seed(7)
PRECIO = {"CEM-001": 58, "CEM-002": 64, "CEM-003": 60, "FIE-001": 42, "FIE-002": 68, "FIE-003": 98, "FIE-004": 172, "LAD-001": 3, "LAD-002": 2,
          "VIG-001": 86, "VIG-002": 112, "VIG-003": 140, "CAS-001": 16, "CAS-002": 19, "CLA-001": 14, "CLA-002": 15, "ALA-001": 16}
OPC = {"economica": dict(cem="CEM-001", fie="FIE-001", cas="CAS-001", h=12, lad=6, ref=0),
       "estandar": dict(cem="CEM-003", fie="FIE-002", cas="CAS-001", h=12, lad=18, ref=1),
       "reforzada": dict(cem="CEM-002", fie="FIE-003", cas="CAS-002", h=15, lad=18, ref=2)}
TRAMOS = [(0, 1999.99, 80), (2000, 3999.99, 60), (4000, 5999.99, 40)]
calles = ["Av. Juan Pablo II", "Calle 3 Villa Dolores", "Av. 6 de Marzo", "Zona Ceja", "Villa Adela", "Av. Panorámica", "Zona Satélite", "Av. Costanera"]

def q(v): return "'" + str(v).replace("'", "''") + "'"
def armar(tipo, o, luz, ancho, huecos, caras):
    c = consumos(tipo, {"luz": luz, "ancho": ancho, "caseton_h": o["h"], "huecos": huecos, "caras": caras, "refuerzo": o["ref"]},
                 desp=random.uniform(0.03, 0.09), ruido=random.gauss(1, 0.03))
    it = []
    if tipo == "losa":
        n_v, tr, lt, cas = geometria_losa(luz, ancho)
        ln = 3 if lt + 0.2 <= 3 else (4 if lt + 0.2 <= 4 else 5)
        it += [({3: "VIG-001", 4: "VIG-002", 5: "VIG-003"}[ln], n_v * tr), (o["cas"], math.ceil(cas * 1.03)), (o["cem"], math.ceil(c["cemento_bolsas"])),
               (o["fie"], math.ceil(c["fierro_m"] / 12)), ("ALA-001", max(1, math.ceil(c["alambre_kg"]))), ("CLA-002", max(1, math.ceil(c["clavos_kg"])))]
    else:
        it += [("LAD-001" if huecos == 6 else "LAD-002", math.ceil(c["ladrillos"])), (o["cem"], math.ceil(c["cemento_bolsas"])),
               ("FIE-001", max(1, math.ceil(c["fierro_m"] / 12))), ("ALA-001", max(1, math.ceil(c["alambre_kg"]))), ("CLA-001", max(1, math.ceil(c["clavos_kg"])))]
    return [(c_, q_) for c_, q_ in it if q_ > 0]

out = ["SET NAMES utf8mb4;", "USE ferreteria_jerusalen;",
       "-- Datos de DEMOSTRACIÓN: clientes y cotizaciones confirmadas simuladas.",
       "INSERT INTO usuarios (rol_id,nombre,apellido,usuario,email,telefono,password_hash) SELECT 4,n,a,u,CONCAT(u,'@demo.bo'),t,(SELECT password_hash FROM usuarios WHERE usuario='cliente') FROM (",
       "SELECT 'Luis' n,'Choque' a,'demo_luis' u,'71110001' t UNION ALL SELECT 'Rosa','Mamani','demo_rosa','71110002' UNION ALL SELECT 'Jorge','Villca','demo_jorge','71110003' UNION ALL SELECT 'Elena','Condori','demo_elena','71110004' UNION ALL SELECT 'Pedro','Nina','demo_pedro','71110005') d;"]
hoy = datetime.date.today()
for n in range(1, 121):
    tipo = "losa" if random.random() < 0.55 else "muro"
    opc = random.choices(["economica", "estandar", "reforzada"], [0.35, 0.45, 0.20])[0]; o = OPC[opc]
    if tipo == "losa": luz = round(random.uniform(2.5, 6.0), 1); ancho = round(random.uniform(3, 10), 1); huecos = caras = 0
    else: luz = round(random.uniform(3, 25), 1); ancho = round(random.choice([2.2, 2.5, 2.7, 3.0]), 1); huecos = o["lad"]; caras = random.choice([0, 1, 2])
    items = armar(tipo, o, luz, ancho, huecos, caras)
    if random.random() < 0.15: items.append(("CAS-001" if tipo == "muro" else "CLA-001", random.randint(1, 3)))  # compras sueltas variadas
    sub = round(sum(PRECIO[c] * k for c, k in items), 2)
    ent = random.random() < 0.6; ce = 0 if not ent else next((t[2] for t in TRAMOS if t[0] <= sub <= t[1]), 40)
    dias = random.randint(1, 180); fecha = (hoy - datetime.timedelta(days=dias)).strftime("%Y-%m-%d") + f" {random.randint(8,18):02d}:{random.randint(0,59):02d}:00"
    cod = f"DEMO-{n:04d}"; cli = random.choice(["cliente", "demo_luis", "demo_rosa", "demo_jorge", "demo_elena", "demo_pedro"])
    desc = (f"Losa alivianada {luz} x {ancho} m" if tipo == "losa" else f"Muro de ladrillo de {huecos} huecos {luz} x {ancho} m") + f" · Opción {opc.capitalize()}"
    params = json.dumps({"luz": luz, "ancho": ancho} | ({"huecos": huecos, "caras": caras} if tipo == "muro" else {}))
    out.append("INSERT INTO cotizaciones (codigo,cliente_id,vendedor_id,estado,subtotal,costo_entrega,total,con_entrega,direccion_entrega,observacion,origen,descripcion_obra,obra_tipo,obra_params,obra_opcion,enviado_whatsapp,creado_en,confirmada_en) VALUES "
               f"({q(cod)},(SELECT id FROM usuarios WHERE usuario={q(cli)}),(SELECT id FROM usuarios WHERE usuario='vendedor'),'confirmada',{sub},{ce},{sub+ce},{int(ent)},{q(random.choice(calles)) if ent else 'NULL'},'Dato de demostración','obra',{q(desc)},{q(tipo)},{q(params)},{q(opc)},1,{q(fecha)},{q(fecha)});")
    for c, k in items:
        out.append(f"INSERT INTO cotizacion_detalle (cotizacion_id,material_id,cantidad,precio_unitario,subtotal,sugerido_ia) VALUES ((SELECT id FROM cotizaciones WHERE codigo={q(cod)}),(SELECT id FROM materiales WHERE codigo={q(c)}),{k},{PRECIO[c]},{round(PRECIO[c]*k,2)},1);")
dest = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "database", "seed_demo_historial.sql")
open(dest, "w", encoding="utf-8").write("\n".join(out) + "\n"); print("ok", dest, len(out), "sentencias")
