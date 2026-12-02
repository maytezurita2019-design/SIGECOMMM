# Selenium recuperado

Se recuperaron los nueve scripts disponibles en `C:\xampp\htdocs\SIGECOM_PRUEBAS\tests\Selenium` y ChromeDriver. Esa copia es anterior a los últimos cambios del proyecto; no garantiza recuperar exactamente la última versión eliminada. La protección `entorno_seguro.php` se reconstruyó.

Los scripts pueden crear registros. No se ejecutaron durante la recuperación. Las pruebas independientes de PHPUnit no requieren recuperar toda la suite Feature/Unit.

Antes de ejecutarlos, prepara un servidor de pruebas independiente y comprueba su conexión real. No uses el servidor principal del puerto 8000. Configura en PowerShell:

```powershell
$env:SIGECOM_TEST_URL = 'http://127.0.0.1:8059'
$env:SIGECOM_TEST_DB = 'combustible_gams_pruebas'
$env:SIGECOM_TEST_EMAIL = '<usuario de pruebas>'
$env:SIGECOM_TEST_PASSWORD = '<contraseña de pruebas>'
# Solo después de comprobar que ese servidor usa la base de pruebas:
$env:SIGECOM_SELENIUM_ALLOW_WRITES = '1'
```

La protección comprueba las variables y bloquea los puertos 80, 443 y 8000. No certifica la conexión PostgreSQL del servidor remoto: debes comprobarla antes de autorizar escrituras. No inicia servidores, no cambia contraseñas y no prepara datos automáticamente.

ChromeDriver debe ser compatible con la versión de Chrome instalada. El ejecutable recuperado no se actualizó ni se inició. Con un destino aislado confirmado y ChromeDriver escuchando en 9515, cada script se ejecuta individualmente con PHP, por ejemplo `C:\xampp\php\php.exe tests/Selenium/LoginTest.php`.

Se conservaron los escenarios originales. Sus selectores y expectativas pueden necesitar ajustes a la interfaz actual. No se restauraron perfiles, capturas ni resultados antiguos de `output/`.
