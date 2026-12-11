SET NAMES utf8mb4;
USE ferreteria_jerusalen;

INSERT INTO roles (id,nombre,descripcion) VALUES
(1,'SuperAdmin','Gestiona usuarios, roles, seguridad, configuración y respaldos del sistema'),
(2,'Admin','Dueño: catálogo, inventario, precios, reportes y alertas'),
(3,'Vendedor','Atiende cotizaciones y ventas, con recomendaciones de IA'),
(4,'Cliente','Consulta materiales y solicita cotizaciones');

-- Usuarios de prueba (cambiar las contraseñas en producción)
-- superadmin / Super123*   admin / Admin123*   vendedor / Vendedor123*   cliente / Cliente123*
INSERT INTO usuarios (rol_id,nombre,apellido,usuario,email,telefono,password_hash) VALUES
(1,'Joel','Kenaut','superadmin','superadmin@jerusalen.bo','70000001','$2y$10$bjfr/kzei2/LF/snBLGoiuSs1vky8f9M1UONmyi59EDFkHUXVrihi'),
(2,'Dueño','Jerusalén','admin','admin@jerusalen.bo','70000002','$2y$10$KkplQwh4GQggI33c1aONKOeH6WBziOSDT11MqwYUG3hVDhZs.o73G'),
(3,'Carlos','Mamani','vendedor','vendedor@jerusalen.bo','70000003','$2y$10$WBlMEKmOl.s3unlHAzKR6.jstA8VYacrtbAZrGH/22mECtuOZqi3O'),
(4,'María','Quispe','cliente','cliente@correo.bo','70000004','$2y$10$ZP0OpAn/7FiDwxEKSypSMuWpUSrfcaxxn9Q6om25NajkPp1we/ij.');

UPDATE usuarios SET permisos='materiales_crear,materiales_editar,materiales_baja,stock,precios,tipo_cambio,entrega,negocio,historial,reportes' WHERE usuario='admin';

INSERT INTO categorias (id,nombre,descripcion) VALUES
(1,'Cemento','Cementos y aglomerantes'),
(2,'Fierro','Barras corrugadas y fierro de construcción'),
(3,'Ladrillo','Ladrillos para muros'),
(4,'Viguetas','Viguetas pretensadas para losas'),
(5,'Casetones','Casetones de plastoformo para losas alivianadas'),
(6,'Clavos','Clavos para encofrado y carpintería de obra'),
(7,'Alambre','Alambre de amarre y recocido');

INSERT INTO configuracion (clave,valor,descripcion) VALUES
('tipo_cambio','6.96','Tipo de cambio Bs por USD'),
('adelanto_pct','10','Porcentaje de adelanto para confirmar un pedido'),
('entrega_gratis_desde','7000','Compra mínima (Bs) para entrega gratis'),
('entrega_gratis_km','7','Radio (km) de entrega gratis'),
('entrega_extra_km','10','Costo adicional (Bs) por cada km después del radio gratis'),
('nombre_negocio','Ferretería Agencia Jerusalén','Nombre comercial'),
('ruta_respaldo','','Ruta de la unidad externa para copias (vacío = carpeta backups/ del proyecto)'),
('ia_ultima_sincronizacion','nunca','Última sincronización del motor de IA'),
('ia_top_n','4','Cantidad de recomendaciones mostradas');

-- Tramos de entrega por DISTANCIA (km) de EJEMPLO (editar desde Admin > Precios y entrega)
INSERT INTO tramos_entrega (km_desde,km_hasta,costo) VALUES
(0,2,30),(2.01,5,50),(5.01,7,70),(7.01,10,100),(10.01,20,150);

INSERT INTO materiales (categoria_id,codigo,nombre,marca,medidas,imagen,descripcion,unidad,precio_usd,precio_bs,stock,stock_minimo,etiquetas) VALUES
(1,'CEM-001','Cemento Viacha Eco Premium Plus IP-30','Soboce','Bolsa 50 kg','assets/materiales/cemento_viacha.jpg','Cemento de uso general, alta resistencia inicial','bolsa',NULL,58,400,50,'cemento mezcla concreto losa columna muro revoque fundacion'),
(1,'CEM-002','Cemento Ecebol IP-40','Ecebol','Bolsa 50 kg','assets/materiales/cemento_ecebol.jpg','Alta resistencia para losas, vigas y columnas','bolsa',NULL,64,250,40,'cemento mezcla concreto losa columna viga fundacion'),
(1,'CEM-003','Cemento Camba uso general IF-30','Itacamba','Bolsa 50 kg','assets/materiales/cemento_camba.jpg','Portland con filler calizo para uso general','bolsa',NULL,60,300,40,'cemento mezcla concreto losa columna muro revoque'),
(2,'FIE-001','Fierro corrugado 8 mm','Ecebol','Ø 8 mm × 12 m','assets/materiales/fierro_ecebol.jpg','Estribos, malla de repartición y refuerzo liviano','barra',NULL,42,300,40,'fierro refuerzo estribo columna viga losa alambre'),
(2,'FIE-002','Fierro corrugado 10 mm','Aceros Arequipa','Ø 10 mm × 12 m','assets/materiales/fierro_arequipa.jpg','Refuerzo de losas, vigas y columnas','barra',NULL,68,280,40,'fierro refuerzo columna viga losa fundacion alambre'),
(2,'FIE-003','Fierro corrugado 12 mm','Aceros Arequipa','Ø 12 mm × 12 m','assets/materiales/fierro_arequipa.jpg','Refuerzo estructural','barra',NULL,98,200,30,'fierro refuerzo columna viga fundacion alambre'),
(2,'FIE-004','Fierro corrugado 16 mm','Las Lomas','Ø 16 mm × 12 m','assets/materiales/fierro_lomas.jpg','Refuerzo estructural pesado','barra',NULL,172,120,20,'fierro refuerzo columna viga fundacion alambre'),
(3,'LAD-001','Ladrillo 6 huecos','La Cerámica','24 × 12 × 18 cm','assets/materiales/ladrillo_6.jpg','Muros de cerramiento y tabiques','unidad',NULL,3,8000,1000,'ladrillo muro cerramiento cemento revoque'),
(3,'LAD-002','Ladrillo 18 huecos gambote','Ceramitex','24 × 12 × 9 cm','assets/materiales/ladrillo_18.jpg','Muros portantes y divisorios','unidad',NULL,2,12000,1500,'ladrillo muro portante cemento revoque'),
(3,'LAD-003','Ladrillo adobito','Artesanal','24 × 12 × 6 cm','assets/materiales/placeholder.svg','Muros vistos','unidad',NULL,2,3000,500,'ladrillo muro cemento'),
(4,'VIG-001','Vigueta pretensada 3 m','Pretec','Largo 3 m','assets/materiales/vigueta.jpg','Losa alivianada hasta 3 m de luz','unidad',NULL,86,150,20,'vigueta losa casetones plastoformo fierro cemento alambre'),
(4,'VIG-002','Vigueta pretensada 4 m','Pretec','Largo 4 m','assets/materiales/vigueta.jpg','Losa alivianada hasta 4 m de luz','unidad',NULL,112,150,20,'vigueta losa casetones plastoformo fierro cemento alambre'),
(4,'VIG-003','Vigueta pretensada 5 m','Pretec','Largo 5 m','assets/materiales/vigueta.jpg','Losa alivianada hasta 5 m de luz','unidad',NULL,140,100,15,'vigueta losa casetones plastoformo fierro cemento alambre'),
(5,'CAS-001','Casetón de plastoformo 12 cm','Poliestireno','100 × 40 × 12 cm','assets/materiales/caseton.jpg','Alivianamiento de losa (altura 12 cm)','unidad',NULL,16,900,100,'casetones plastoformo losa vigueta cemento fierro'),
(5,'CAS-002','Casetón de plastoformo 15 cm','Poliestireno','100 × 40 × 15 cm','assets/materiales/caseton.jpg','Alivianamiento de losa (altura 15 cm)','unidad',NULL,19,700,100,'casetones plastoformo losa vigueta cemento fierro'),
(6,'CLA-001','Clavo 2 pulgadas','Constructor','2 pulg. (5 cm), por kg','assets/materiales/clavo_constructor.jpg','Encofrado liviano','kg',NULL,14,200,30,'clavo encofrado madera alambre'),
(6,'CLA-002','Clavo 3 pulgadas','Pramec','3 pulg. (7,5 cm), por kg','assets/materiales/clavo_pramec.jpg','Encofrado y apuntalado','kg',NULL,15,220,30,'clavo encofrado madera alambre'),
(6,'CLA-003','Clavo 4 pulgadas','Constructor','4 pulg. (10 cm), por kg','assets/materiales/clavo_constructor.jpg','Encofrado pesado','kg',NULL,15,180,30,'clavo encofrado madera alambre'),
(7,'ALA-001','Alambre de amarre N.º 16','Aceros Arequipa','Calibre 16 (1,65 mm), por kg','assets/materiales/alambre_arequipa.jpg','Amarre de armaduras','kg',NULL,16,260,40,'alambre amarre fierro refuerzo columna viga losa'),
(7,'ALA-002','Alambre recocido N.º 18','Aceros Arequipa','Calibre 18 (1,24 mm), por kg','assets/materiales/alambre_arequipa.jpg','Amarre fino','kg',NULL,17,230,40,'alambre amarre fierro refuerzo losa');
