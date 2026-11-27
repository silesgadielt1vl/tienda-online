# TuTienda — Sistema web de tienda online

Implementación completa (PHP + PDO + MariaDB/MySQL, sin frameworks) del sistema
descripto en `Documentacion Tienda Online/` (`Plan tienda online.docx`, `Tienda
online.docx`, los 13 diagramas SVG y los wireframes `usuario.pdf` y `admin.pdf`).
Pensado para correr 100% local con XAMPP.

## 1. Instalación en XAMPP (Windows/Mac/Linux)

1. Copiá el proyecto dentro de `htdocs` como `C:\xampp\htdocs\tienda-online\`.
   - Si usás otro nombre de carpeta, actualizá `BASE_URL` en `config/config.php`.
2. Abrí el **Panel de Control de XAMPP** y arrancá **Apache** y **MySQL**.
3. Creá e inicializá la base de datos:
   - Instalación limpia: importá `database/schema.sql` y luego `database/seed.sql`
     en phpMyAdmin (o con `mysql -u root < database/schema.sql`).
   - Si ya tenías la base creada: ejecutá `php database/migrate.php` para aplicar
     de forma idempotente todas las tablas y columnas nuevas sin perder datos.
4. Entrá a **`http://localhost/tienda-online/index.php`** (portal público).
5. Backoffice: **`http://localhost/tienda-online/admin/login.php`** (o `admin/index.php`).

### Usuarios de prueba (contraseña para todos: `123456`)
| Email | Rol | Acceso |
|---|---|---|
| `admin@tutienda.local` | Administrador | Acceso total al backoffice |
| `operador@tutienda.local` | Operador de pedidos | Permisos editables en Usuarios y roles |
| `cliente@tutienda.local` | Cliente | Tienda pública y panel Mi Cuenta |

## 2. Estructura ordenada del proyecto

```
tienda-online/
├─ api/                     Endpoints JSON ligeros (ej: cálculo de envío por CP)
├─ admin/                   Backoffice completo (18 pantallas alineadas al wireframe)
│  ├─ login.php             Login corporativo separado con bloqueo tras 5 intentos
│  ├─ index.php             Resumen (KPIs, ventas por mes, estados, alertas)
│  ├─ pedidos.php / pedido_detalle.php   Gestión y cancelación con motivos
│  ├─ pagos.php             Conciliación de pagos colgados y eventos HMAC
│  ├─ reclamos.php / reclamo_detalle.php Conversación, notas internas y resolución
│  ├─ productos.php / producto_editar.php Maestro de artículos, grilla e imágenes por color
│  ├─ categorias.php        Categorías jerárquicas
│  ├─ inventario.php        Inventario por variante, ajuste y movimientos de stock
│  ├─ cupones.php           Cupones y descuentos automáticos (pestañas)
│  ├─ clientes.php          Clientes, baja lógica e historial
│  ├─ usuarios.php          Usuarios internos y matriz editable de roles/permisos
│  ├─ reportes.php          Reportes gráficos y exportación CSV
│  ├─ notificaciones.php    Cola de correos con vista previa HTML y reintentos
│  ├─ configuracion.php     Zonas de envío por CP, parámetros y catálogos de motivos
│  └─ cron/                 Utilidades opcionales de mantenimiento
├─ assets/css/              style.css (portal público) y admin.css (backoffice)
├─ config/                  config.php y db.php (PDO)
├─ cuenta/                  Panel del cliente (pedidos, detalle, reclamo, reclamos, datos, direcciones)
├─ database/                schema.sql, seed.sql y migrate.php (idempotente)
├─ includes/                Lógica de negocio en PHP puro (auth, cart, catalogo, configuracion,
│                           helpers, inventario, mailer, pagos, pedidos, pricing, reclamos, reportes)
├─ pago-simulador/          Módulo aparte PagoSim (iniciar, procesar, consultar, webhook_enviar)
├─ pago/notificar.php       Webhook HMAC de la tienda
├─ pedido/retorno.php       Retorno del navegador (nunca confía en la URL; consulta BD)
├─ uploads/                 Imágenes de productos y adjuntos de reclamos (protegidos con .htaccess)
└─ index.php, producto.php, carrito.php, checkout.php, login.php, registro.php, recuperar.php, restablecer.php, contacto.php, legal.php
```

## 3. Reglas clave implementadas

- **Variantes y stock (RF-01/RF-02)**: el stock vive en `variantes` (`talle × color`). Los artículos/combinaciones sin stock siguen visibles con banner `"Sin stock"`, pero deshabilitados para compra.
- **Carrito persistente y fusión (RF-03)**: cookie de 90 días para visitantes y fusión automática al iniciar sesión con revalidación de stock y precios.
- **Concurrencia de stock y precios en servidor (RF-05)**: `pedido_crear()` usa transacción SQL + `SELECT ... FOR UPDATE` sobre `variantes` y recalcula precios, descuentos, cupón y envío por CP en el servidor.
- **Descuentos + cupón (RF-07/RF-12)**: primero se aplica el mejor descuento automático vigente (producto o categoría, sin acumular entre sí) y luego un único cupón (con tope y control de un uso por usuario).
- **PagoSim y contrato HMAC (RF-06)**: redirección y webhook POST independientes, firma HMAC-SHA256, idempotencia por `evento_externo_id` y reconciliación contra `pago-simulador/consultar.php`.
- **Reclamos y cancelaciones (RF-10)**: pedidos `pendiente_pago` se cancelan directo (cliente, admin o vencimiento automático a los 30 min); pedidos pagados se gestionan vía reclamo con hilo de mensajes, notas internas y reposición idempotente de stock.
- **Permisos granulares en servidor (RF-11)**: la matriz de roles/permisos en `admin/usuarios.php` se valida en cada endpoint mediante `require_permiso()`.
