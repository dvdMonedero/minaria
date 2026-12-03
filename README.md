# DOS Web + Minaria (HTML + JavaScript + PHP)

Este proyecto sustituye React y Node.js por HTML, JavaScript y PHP. La terminal mantiene el funcionamiento DOS: cada comando aparece junto a su prompt, se muestra la salida y vuelve a aparecer el prompt con la ubicación actual.

## Requisitos

- PHP 8.0 o superior
- MySQL 8
- PHP PDO MySQL habilitado
- Servidor web (Apache, Nginx o PHP integrado para pruebas)
- La función `mail()` configurada en el servidor para enviar confirmaciones de correo

## Instalación

1. Importa `sql/minaria-original.sql` solo si aún no has importado tu base de datos Minaria. Si ya tienes Minaria instalada, no lo importes de nuevo.
2. En la base de datos de Minaria, ejecuta `sql/migration.sql`. Añade únicamente dos campos a `aa_usuario` para la verificación de correo: `verification_token_hash` y `verification_expires_at`.
3. Copia `config/config.example.php` como `config/config.php`.
4. Edita `config/config.php` e introduce las credenciales de MySQL, URL de la aplicación y correo remitente.
5. Sube el contenido de esta carpeta directamente a `public_html/minaria/` (o a la carpeta `minaria` dentro del directorio web de tu hosting).
6. Accede a `https://www.espadayescudo.com/minaria/`. No necesitas redirección ni carpeta `public`.

## Credenciales MySQL

Se configuran en `config/config.php`:

```php
'db' => [
    'host' => 'localhost',
    'port' => 3306,
    'name' => 'NOMBRE_BASE_DATOS',
    'user' => 'USUARIO_MYSQL',
    'password' => 'CONTRASEÑA_MYSQL',
    'charset' => 'utf8mb4',
],
```

No publiques ni compartas `config/config.php`.

## Comandos

### Raíz
- `HELP`
- `DIR`
- `REGIONS`
- `CD nombre_region`
- `EXPLORE` (inicia exploración o muestra el progreso; al completarse crea una región)
- `RESOURCES`
- `RESET` (pone a cero los seis recursos tras pedir confirmación; conserva regiones, edificios y producción)
- `LOGIN`
- `SIGNUP`
- `VERIFY` (reenviar correo de verificación)
- `LOGOUT`
- `PWD`
- `CLEAR`

### Dentro de una región
- `DIR`
- `CD ..`
- `RESOURCES`
- `BUILDINGS`
- `BUILD id`
- `RESET` (pone a cero los seis recursos tras pedir confirmación; conserva regiones, edificios y producción)
- `PWD`
- `CLEAR`
- `LOGOUT`

## Persistencia

Se reutilizan las tablas existentes de Minaria:
- `aa_usuario`
- `aa_usuario_region`
- `aa_region`
- `aa_tipo_region`
- `aa_adjetivos_region`
- `aa_exploracion`
- `aa_edificio`
- `aa_edificiorequiere`
- `aa_region_edificio`
- `aa_idioma`

No se crean tablas nuevas. El nivel de edificio por región se almacena en `aa_region_edificio`, y la verificación de correo utiliza dos campos añadidos a `aa_usuario`.

## Notas
- Los usuarios nuevos comienzan con 100 de piedra y 100 de madera, y reciben una región inicial generada al azar.
- La exploración dura 30 minutos por defecto; se cambia con `exploration_minutes` en config.
- Los usuarios existentes con contraseñas SHA-256 pueden iniciar sesión; los nuevos usuarios se guardan usando `password_hash()` de PHP.
- El juego se muestra en blanco y negro, sin bordes, subrayados, colores, sombras ni estilos decorativos.
