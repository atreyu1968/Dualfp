# DualFP Conecta A&G 4.0 — dossier de publicación

**Estado:** candidata RC3, cierre de estabilización E9. No declarar estable hasta aceptación en un entorno Ubuntu aislado y autorización del responsable. No se ha desplegado esta revisión en producción.

## Alcance funcional consolidado

| Área | Cambios incluidos |
|---|---|
| Captación | Directorio, primer contacto autorizado, registro empresarial y renovación anual; bajas y duplicados controlados. |
| Plazas | Capacidad pactada por empresa, acuerdos por grupo, alternativas y asignación colectiva con control de concurrencia. |
| Seguimiento | Calendarios particulares, festivos, asistencia, recuperación y conservación del historial. |
| Documentación | Convenios de vigencia independiente, expedientes y portafirmas con huellas verificables; no certificación jurídica automática. |
| Perfiles | Administración, docentes y cotutores, empresa, tutor empresarial, dirección y firmantes autorizados. |
| Comunicaciones | Colas, recordatorios, recepción de correo, diagnóstico y trabajador automático. |
| Interfaz | Menús exclusivos, controles móviles, portal de empleo, calculadora de 300 horas. |
| Administración técnica | Diagnóstico de integridad, estado de trabajador, revisión instalada y copia previa a actualización. |
| Seguridad y recuperación | Sesiones revalidadas, descargas protegidas, verificación de copias, retorno del código anterior. |

No se realiza la evaluación académica en DualFP ni se reemplazan GDCAN ni los procedimientos oficiales.

## Evidencias y condiciones de publicación

- E1–E6: [CI completo aprobado](https://github.com/atreyu1968/Dualfp/actions/runs/46199122099).
- E8: [CI de 8c5936b](https://github.com/atreyu1968/Dualfp/actions/runs/46199527850): local y HTTP aprobados; navegador pendiente de corrección de la prueba bajo CSP.
- E9: comprobar [Actions](https://github.com/atreyu1968/Dualfp/actions) para la revisión exacta. Tres trabajos verdes obligatorios para continuar con aceptación. No considerar este dossier prueba de ejecución.

## Despliegue de una revisión aprobada

Realizar primero en una máquina virtual Ubuntu 24.04 aislada con datos ficticios. El actualizador detiene Apache: utilizar ventana de mantenimiento en servidor dedicado. No enviar correos reales ni habilitar tareas automáticas sobre una copia de producción sin aislar primero su red y credenciales.

Sustituir SHA_COMPLETO por los 40 caracteres de la revisión aprobada (no un identificador abreviado). El parámetro --revision exige que main siga siendo esa revisión; si cambió, el actualizador cancela. No es un selector para versiones históricas.

```bash
REV=SHA_COMPLETO
cd /tmp
curl -fL --retry 3 "https://raw.githubusercontent.com/atreyu1968/Dualfp/$REV/update.sh" -o dualfp-update.sh
bash -n dualfp-update.sh
# Revisar el script antes de ejecutarlo.
sudo bash dualfp-update.sh --revision "$REV"
```

Antes de confirmar: verificar espacio libre, copia externa privada previa, revisión aprobada, acceso por consola y ventana de mantenimiento. Después, comprobar:

```bash
sudo apache2ctl configtest
systemctl is-active apache2 fpdual-worker.timer
sudo systemctl list-timers fpdual-worker.timer
sudo cat /usr/local/lib/fpdual/revision
sudo journalctl -u fpdual-worker.service -n 30 --no-pager
```

No publicar registros con datos personales o secretos. Comprobar HTTPS, acceso por los perfiles autorizados, datos y documentos. En el ensayo, realizar los [casos de aceptación](aceptacion.md) y la restauración de una copia privada en un entorno aislado. La verificación de tar no sustituye la recuperación ensayada del servicio.

## Acta de aceptación (pendiente)

- Revisión Git:
- Entorno y fecha:
- Responsable:
- CI local / HTTP / navegador:
- Resultado de los casos A01–A35 y evidencias:
- Copia externa y restauración comprobada:
- Prueba de entrega autorizada:
- Incidencias abiertas y decisión:
- Aprobación para desplegar / rechazo:

Si hay fallos, conservar copia e información diagnóstica y no aprobar el paso a estable. No restaurar datos antiguos automáticamente.

## Límites y trabajos operativos pendientes

Prueba real de systemd y HTTPS, restauración completa en Ubuntu, entrega real autorizada mediante Resend, revisión en otros navegadores y dispositivos, periodicidad y custodia externa de copias, trazabilidad individual histórica de campañas. La aplicación no certifica el cumplimiento del RGPD ni la validez jurídica de las firmas. Las pruebas de producción y la aprobación son independientes de la publicación de código en GitHub.
