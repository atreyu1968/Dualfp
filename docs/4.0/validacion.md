# Validación automatizada 4.0 RC3

Ejecutar en una copia del repositorio con PHP CLI y las extensiones requeridas:

```bash
bash tests/validate.sh
```

El ejecutor comprueba sintaxis PHP y Bash, comprueba JavaScript si Node está instalado y ejecuta siete suites PHP independientes con fixtures ficticios. Detecta salidas HTML inesperadas de fail() aunque PHP termine con código cero, y requiere al menos una aserción OK por suite. Los avisos de PHP hacen fallar la suite. No se utilizan credenciales de producción ni destinatarios reales. Las pruebas HTTP y de recuperación siguen siendo una fase separada.

El actualizador invoca este ejecutor antes de detener servicios o copiar archivos. No omitirlo si falla. La integración continua ejecuta las mismas pruebas en Ubuntu 24.04 y, en un trabajo independiente, cinco suites HTTP con datos y correo simulados. Un resultado verde no sustituye el protocolo de aceptación ni demuestra el estado del servidor real.

Evidencia histórica: la revisión 39db192fffad252bc6cc7d47860c31c837420bc1 superó ambos trabajos de [GitHub Actions](https://github.com/atreyu1968/Dualfp/actions/runs/46197504663), siete suites PHP y cinco HTTP. La revisión de cierre debe superar su propia ejecución. Pendientes: despliegue y aceptación en Ubuntu aislado, restauración probada y envío real autorizado. No declarar estable hasta completar dichas comprobaciones.
