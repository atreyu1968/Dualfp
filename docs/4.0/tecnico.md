# Manual técnico de Ubuntu y recuperación

## Arquitectura
Ubuntu Server 24.04 LTS recomendado, Apache, PHP 8.1 o superior, extensiones curl, fileinfo, iconv, openssl, session, mbstring y sodium; Poppler (pdfsig) para el diagnóstico local de firmas. No requiere MySQL. Código en /var/www/fpdual; configuración privada /etc/fpdual/config.php; datos /var/lib/fpdual; trabajador /usr/local/lib/fpdual/worker.php. El temporizador systemd se programa cada minuto. El acceso web requiere HTTPS. Consulte el [README principal](../../README.md) para instalación, proxy de confianza y Cloudflare Tunnel. No desactive TLS.

## Instalación nueva
En servidor dedicado, con DNS y acceso a Internet, revise las instrucciones del README y el instalador antes de ejecutarlo como root. Configure dominio y certificado; cree credenciales administrativas robustas. Configure Resend desde la interfaz, no desde repositorios. No use un seed privado en un repositorio público.
En instalación existente utilice únicamente el actualizador:

```bash
cd /tmp
wget -O dualfp-update.sh https://raw.githubusercontent.com/atreyu1968/Dualfp/main/update.sh
bash -n dualfp-update.sh
less dualfp-update.sh
sudo bash dualfp-update.sh
```

Confirme en terminal interactiva. El script valida PHP y ejecuta la prueba RC con datos ficticios antes de mantenimiento. Si falla, no omita la prueba: conserve el error y revise el código. Espera al trabajador, detiene Apache y guarda copia privada antes de sustituir código. Intenta restaurar código si falla la sustitución; no restaura automáticamente datos.
No confunda la revisión publicada con la instalada.

## Verificaciones posteriores
```bash
sudo cat /usr/local/lib/fpdual/revision
sudo apache2ctl configtest
sudo systemctl status apache2 fpdual-worker.timer --no-pager
sudo systemctl list-timers fpdual-worker.timer
sudo journalctl -u fpdual-worker.service -n 50 --no-pager
sudo ls -lh /var/backups/fpdual/
```
Compruebe acceso HTTPS, diagnóstico de integridad y última ejecución registrada. El trabajador puede omitir un turno si otro proceso tiene el bloqueo. Un aviso tras 15 minutos requiere revisión; no equivale por sí solo a caída del servicio. Correo configurado no significa correo entregado. Realice un envío controlado y consulte los eventos de Resend sin divulgar claves.

## Copias y recuperación
Las copias de actualización se guardan en /var/backups/fpdual/ con acceso restringido. Incluyen datos personales, claves, configuración y documentos. Mantenga copias externas cifradas, controle espacio, defina retención con el centro y pruebe restauración en entorno aislado.
No extraiga una copia directamente sobre producción en funcionamiento. Antes de una recuperación completa: identifique la copia y revisión, verifique tar -tzf ARCHIVO, acuerde ventana de mantenimiento, detenga el temporizador, espere a la finalización del trabajador sin interrumpir envíos y detenga Apache. Realice una copia del estado actual, incluso si hay incidencias. Extraiga la copia primero en un directorio aislado, compruebe estructura, permisos y consistencia. Restaure código/configuración/datos como conjunto coherente únicamente tras autorización, preservando cambios posteriores si corresponde. Compruebe PHP, Apache y propiedad de archivos, recargue systemd y arranque los servicios que correspondan. Valide acceso y registros antes de reactivar envíos.
No se proporciona un comando destructivo de restauración automática: la selección de copia, tratamiento de datos posteriores y rutas efectivas requieren revisión del responsable técnico.

## Seguridad operativa
No exponga /etc/fpdual ni /var/lib/fpdual al servidor web. No publique backups, archivos de alumnos, API keys ni logs privados. Revise usuarios, permisos y certificados. No habilite automatismos hasta completar las pruebas de aceptación. Mantenga el sistema actualizado y registre cambios de revisión.

### Recibo de copia en el centro de administración técnica
El actualizador publica, tras la comprobación del listado TAR y una actualización completada, un recibo sin rutas ni credenciales en /usr/local/lib/fpdual/backup-status.json. Contiene fecha y tamaño registrados; el archivo real permanece bajo /var/backups/fpdual, protegido con permisos 0700/0600. Se advierte si han transcurrido más de siete días (umbral informativo, no política de retención). Si no hay recibo, compruebe las copias por consola. No se acredita existencia actual, restaurabilidad ni una copia externa. El actualizador no programa copias periódicas. Mantenga la política de copias del centro y realice pruebas de recuperación aisladas.

### Integridad física de documentos
En Administración > Diagnóstico de integridad, pulse Comprobar archivos. Se revisan 25 identificadores por página de todos los cursos, incluidos documentos archivados y versiones de firma rechazadas. Se comprueba tamaño cuando consta y SHA-256 hasta 10 MiB cuando existe una huella registrada. El inventario de posibles huérfanos de la primera página examina hasta 10.000 entradas, excluyendo los lotes temporales. No borra ni recupera archivos, ni acredita validez de certificados. Revise las páginas restantes y cualquier límite o ausencia de huella; confirme referencias y copias antes de una intervención.

### Descargas y sesiones
La sesión se invalida si la cuenta desaparece, cambia de rol o cambia de empresa, además de los cambios de contraseña. Las descargas de documentos, convenios, portafirmas y exportaciones ZIP comprueban identificadores privados, enlaces simbólicos, tamaño máximo de 10 MiB por archivo y huella SHA-256 cuando consta. Los ZIP limitan el total documental a 30 MiB según los bytes leídos. Un documento histórico sin huella puede descargarse si su acceso está autorizado, salvo versiones de firma que requieren huella. Ante error de integridad, revise el diagnóstico; no altere los hashes para eludirlo. La validación no certifica el cumplimiento del RGPD ni sustituye una auditoría externa.

### Verificación de copias y recuperación (E8)
El actualizador detiene Apache y espera a que termine el trabajador, adquiere el bloqueo privado de datos y crea una copia con permisos 0600. Antes de sustituir archivos, verifica gzip, el listado tar y la comparación de contenido y metadatos con la instalación detenida. Si el arranque falla, restaura código y unidades, y retira únicamente los archivos gestionados que no existían antes. Nunca restaura automáticamente la base de datos ni las credenciales, para no perder cambios legítimos. La restauración integral de datos es una operación manual de mantenimiento: conserve la instalación actual y compruebe primero la extracción en una carpeta privada aislada. La prueba tests/backup_test.sh usa exclusivamente datos ficticios y no ejecuta systemd ni toca rutas reales. No sustituye una prueba de recuperación en el servidor ni copias externas periódicas.
