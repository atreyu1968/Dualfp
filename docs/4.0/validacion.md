# Validación automatizada 4.0 RC

Ejecutar en una copia del repositorio con PHP CLI y las extensiones requeridas:

```bash
bash tests/validate.sh
```

El ejecutor comprueba sintaxis PHP y Bash, comprueba JavaScript si Node está instalado y ejecuta siete suites PHP independientes con fixtures ficticios. Detecta salidas HTML inesperadas de fail() aunque PHP termine con código cero, y requiere al menos una aserción OK por suite. Los avisos de PHP hacen fallar la suite. No se utilizan credenciales de producción ni destinatarios reales. Las pruebas HTTP y de recuperación siguen siendo una fase separada.

El actualizador invoca este ejecutor antes de detener servicios o copiar archivos. No omitirlo si falla. La integración continua propuesta ejecuta las mismas pruebas en Ubuntu 24.04. Un resultado verde no sustituye el protocolo de aceptación ni demuestra el estado del servidor real.

Estado inicial: pendiente de ejecutar. Consultar los registros de Actions y la salida local; no declarar estable sin resultados.
