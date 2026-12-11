# Sistema Web de Cotización y Recomendación de Materiales — Ferretería Jerusalén

PHP 8 · **MySQL 8** · Python 3 + Scikit-Learn (IA) · Bootstrap 5 (incluido, funciona sin internet)

## Instalación en XAMPP (Windows)
1. Instale XAMPP (Apache + MySQL + PHP 8.x) y Python 3.10+.
2. Copie esta carpeta en `C:\xampp\htdocs\ferreteria_jerusalen`. Inicie Apache y MySQL.
3. En phpMyAdmin → Importar, en este orden: `database/schema.sql`, `database/seed.sql` y (opcional, recomendado para la demo)
   `database/seed_demo_historial.sql` (120 cotizaciones simuladas para que la IA tenga historial desde el primer día).
4. `pip install -r ia/requirements.txt` (si falta Python/Scikit-Learn el sistema usa fórmulas de respaldo en PHP).
5. Revise `app/config.php` (clave de MySQL, comando `python`, ruta de `mysqldump` = `C:\xampp\mysql\bin\mysqldump.exe`).
6. Abra **http://localhost/ferreteria_jerusalen/public/**

## Usuarios de prueba (cambiar en producción)
| Rol | Usuario | Contraseña |
|---|---|---|
| SuperAdmin | superadmin | Super123* |
| Admin (dueño) | admin | Admin123* |
| Vendedor | vendedor | Vendedor123* |
| Cliente | cliente | Cliente123* |

Solo el **SuperAdmin** crea cuentas de personal (Admin, Vendedor, otros SuperAdmin). Los clientes se registran solos.
Al crear o registrar una cuenta, la contraseña pasa por un **evaluador de seguridad** (Débil / Media / Fuerte / Muy fuerte);
si no es confiable el sistema la rechaza. Todos los campos de contraseña tienen el **ojito** para mostrarla u ocultarla.

## Novedades de la IA
1. **Cotización por obra** (Vendedor y Cliente → "Cotizar por obra"): losa alivianada o muro de ladrillo. Con las medidas calcula viguetas, casetones,
   cemento, fierro, alambre, clavos y ladrillos.
2. **Tres presupuestos** (Económica / Estándar / Reforzada) con la diferencia de costo entre ellos.
3. **Alerta de faltantes**: antes de registrar revisa que la lista esté completa (ej. viguetas sin casetones, losa sin cemento ni fierro,
   fierro sin alambre) y permite agregar lo que falta con un clic.
4. **Recomendaciones aprendidas**: similitud de coseno + asociaciones de cotizaciones confirmadas ("el 78 % de las cotizaciones con X también lo llevan").
5. **Cotización por mensaje**: escribir «necesito una losa de 6x8 m» o «muro de 20 m² con ladrillo de 18 huecos y revoque».
   Las suposiciones se muestran al usuario.
6. **Historial de cotizaciones**: queda guardada la obra, la opción elegida, los materiales y los precios del momento; filtros por texto, estado,
   origen y fechas; **duplicar con los precios de hoy** y comparación contra el precio actual.

### Dataset y entrenamiento
- `ia/generar_dataset.py` crea `ia/dataset_obras.csv` (7.000 obras **simuladas** con fórmulas de obra gruesa + variación realista de desperdicio).
- `ia/entrenar.py` entrena un Random Forest (Scikit-Learn) que aprende el consumo por m² de cemento, fierro, alambre, clavos y ladrillos.
  Guarda `modelo_cantidades.joblib` y `metricas.json` (R² y error medio). Se puede reentrenar desde **SuperAdmin → Sistema**.
- `ia/calculadora.py` usa el modelo y lo **valida contra la fórmula de ingeniería**: si la obra está fuera del rango entrenado o la
  predicción se aleja más de 25 %, usa la fórmula.
- **Datos reales:** cuando tenga ventas reales, colóquelas en `ia/dataset_real.csv` (mismas columnas que `dataset_obras.csv`) y reentrene.
  Las fórmulas y constantes están en `ia/formulas.py` y `app/obras.php`; ajústelas con los rendimientos reales de la ferretería.
- ⚠️ Las cantidades son **estimaciones** de obra gruesa y no reemplazan el cálculo de un ingeniero civil.

## Qué hace cada rol
- **SuperAdmin:** crea y administra cuentas (RBAC), bloquea/activa usuarios, ve la auditoría de accesos.
- **Admin/Dueño:** CRUD de materiales con foto, marca y medidas, tipo de cambio, tramos de entrega, datos del negocio,
  dashboard, alertas de stock bajo, historial de precios y reportes (CSV).
- **Vendedor:** cotización por obra, por plano o comprando desde el catálogo, búsqueda por nombre/categoría/compatibilidad, entrega por tramo, recomendaciones, PDF, historial y WhatsApp.
- **Cliente:** registro, catálogo con fotos, cotización por obra, por plano o comprando desde el catálogo, historial, PDF y confirmación por WhatsApp.

## Respaldo diario automático
Programador de tareas de Windows → `C:\xampp\php\php.exe C:\xampp\htdocs\ferreteria_jerusalen\cli\respaldo.php` a diario al cierre de jornada.

## Notas
- Los **tramos de entrega** son de ejemplo (Admin → Precios). Las proformas se envían **solo** al WhatsApp de la empresa (65678238), fijo en el sistema. Entrega gratis (compra mínima, radio en km, adicional por km) y adelanto (10%) se editan en Admin → Precios y entrega.
- Las fotos se asignaron según el nombre de los archivos recibidos; cámbielas desde Admin → Materiales.
- Al confirmar una cotización se descuenta el stock.

## Cambios de la última versión
- Precios mostrados y cotizados en bolivianos **sin decimales** (60,50 se cotiza como 61).
- Se quitó la entrega gratuita por monto; la entrega se cobra solo por tramo (Admin → Precios).
- Se quitaron del menú/pantallas: carga masiva, sección Sistema/respaldos del SuperAdmin y el código visible de los materiales.
- El respaldo automático sigue disponible por línea de comandos (`cli/respaldo.php`).


## Cambios recientes
- El botón de salida dice **Cerrar sesión**; el login ya no recuerda usuario ni contraseña.
- Inicio de sesión y registro usan **Google reCAPTCHA v2** ("No soy un robot"). Cree sus claves en
  https://www.google.com/recaptcha/admin/create (v2 casilla; dominios `localhost` y `127.0.0.1`) y péguelas en
  `app/config.php` (`captcha` → `site` y `secret`). No use las claves de prueba (muestran "for testing purposes only").
  Mientras las claves estén vacías se usa una verificación propia que funciona sin internet.
- Todos los precios se muestran con **Bs.**
- **Entrega a domicilio por distancia:** al activar "Llevar los materiales a mi domicilio" la persona escribe su dirección
  y elige la distancia (tramo en km); el costo sale de los tramos que el Admin configura en Precios y entrega.
  Importante: vuelva a importar `database/schema.sql` y `seed.sql` (cambió la tabla de tramos).
- **Permisos por cuenta:** al crear o editar un Administrador, el SuperAdmin marca qué funciones puede cumplir:
  crear / editar / eliminar materiales, ajustar stock, cambiar precios, tipo de cambio, costos de entrega,
  datos del negocio, ver historial de precios y ver reportes. Solo se muestran las funciones marcadas (menú y
  páginas); lo demás da "Sin permiso". El SuperAdmin puede todo, incluido administrar Materiales y Precios.
  Si ya tiene la base cargada: `ALTER TABLE usuarios ADD permisos VARCHAR(255) NULL;` y luego
  `UPDATE usuarios SET permisos='materiales_crear,materiales_editar,materiales_baja,stock,precios,tipo_cambio,entrega,negocio,historial,reportes' WHERE rol_id=2;`
- **Cotizar con plano (IA propia, sin servicios externos):** la persona sube la foto de cualquier plano de planta y el
  sistema lo lee con su propio lector (`ia/plano/lector.py`: visión por computadora + OCR local + modelo entrenado) y
  muestra de inmediato las tres opciones de presupuesto (losa + muros). La persona puede abrir "Ver o corregir lo que leyó
  la IA" y, si corrige algo, el plano queda guardado en `ia/plano/dataset_real/` para que la IA aprenda.
  - Instalación del lector (una vez): instalar **Tesseract OCR** (Windows: https://github.com/UB-Mannheim/tesseract/wiki,
    marcar idioma Español) y luego `pip install -r ia/plano/requirements.txt`. Si Tesseract no está en el PATH, definir
    la variable `FJ_TESSERACT` con la ruta de `tesseract.exe`.
  - Entrenar / reentrenar: `python ia/plano/entrenar_plano.py` (usa los 240 planos sintéticos de `dataset_sintetico/` y
    todos los planos reales corregidos de `dataset_real/`; para generar más sintéticos: `python ia/plano/generar_planos.py 500`).
    Resultado en `ia/plano/metricas_plano.json`.
  - Funciona mejor con plantas nítidas y con las medidas escritas ("3 mts", "6x9"). Sin medidas escritas, estima la escala
    por el grosor del muro y es menos exacta.
