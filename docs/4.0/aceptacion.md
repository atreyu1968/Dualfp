# Protocolo de aceptación 4.0 RC3

Estado inicial: pendiente de ejecutar en entorno de ensayo/servidor. No certificar la versión estable sin resultados. Utilizar exclusivamente datos ficticios, correo de pruebas y copias aisladas.

| ID | Prueba | Resultado esperado |
|---|---|---|
| A01 | Ejecutar php -l sobre todos los PHP y prueba RC | Sin errores y código de salida 0 |
| A02 | Inicio HTTPS por cada perfil | Acceso al panel correcto |
| A03 | Tutor solicita grupo no autorizado por URL y POST | Denegación, sin datos ni modificación |
| A04 | Empresa solicita documentos de otra entidad | Denegación |
| A05 | Tutor empresarial solicita alumno de otro tutor | Denegación |
| A06 | Cotutores editan la misma ficha simultáneamente | Segundo guardado obsoleto rechazado |
| A07 | Cambiar capacidad mientras está abierto el panel colectivo | Revisión obsoleta rechazada |
| A08 | Asignación colectiva con plazas insuficientes | Ningún cambio guardado |
| A09 | Asignación a otro grupo o sede inválida | Rechazo |
| A10 | Restricción territorial exclusiva | Rechazo en asignación individual y colectiva |
| A11 | Generar propuesta geográfica | Sin modificaciones persistentes hasta confirmación |
| A12 | Reasignar y regresar a empresa previa | Accesos archivados no reactivados |
| A13 | Firma de expediente archivado | No se puede continuar ni enviar aviso automático |
| A14 | Exportar grupo desde cuenta no autorizada | Denegación |
| A15 | Diagnóstico de integridad | Detecta anomalías, no modifica datos |
| A16 | Renovación anual de empresa histórica | Oferta revisable; sin asignación automática |
| A17 | Oferta alternativa de grupo | Confirmación y capacidad coherentes |
| A18 | Convenio próximo a vencer | Aviso correspondiente, sin renovar automáticamente |
| A19 | Trabajador automático en modo prueba | Marca inicio y finalización; sin correo real |
| A20 | Actualización con prueba RC fallida | No sustituye código de producción |
| A21 | Recuperación de copia en entorno aislado | Datos y documentos íntegros, permisos correctos |
| A22 | Vista móvil y escritorio | Formularios legibles y navegación operativa |
| A23 | Centro técnico y consulta manual GitHub | Revisión instalada identificada y comparación prudente; sin secretos |
| A24 | Trabajador con último intento fallido | Estado de error visible incluso si hubo ejecución reciente |
| A25 | Correo aceptado sin evento de entrega | No se presenta como entregado |
| A26 | Copia de actualización y recibo | Archivo privado y recibo legible sin secretos; comprobar antigüedad |
| A27 | Archivo ficticio alterado o ausente | Diagnóstico lo detecta y la descarga protegida falla |
| A28 | Sesión de cuenta reasignada o revocada | Acceso invalidado |
| A29 | Documento común sustituido | Empresa no accede; centro conserva historial |
| A30 | Actualización y arranque de servicios en entorno aislado | Conservación de datos, permisos y revisión; verificar correo simulado |
| A31 | CI de la revisión exacta | Tres trabajos aprobados: local, HTTP y navegador |
| A32 | Actualizador con revisión esperada distinta | Cancela antes de mantenimiento y sustitución de código |
| A33 | Acceso móvil y teclado | Menú cerrado no enfocable; Escape restaura foco |
| A34 | Copia alterada o rollback | Detectar corrupción, restaurar código y conservar datos posteriores |
| A35 | Envío real autorizado y evento del proveedor | Diferenciar aceptación de entrega; no usar destinatarios del alumnado |

Para cada prueba registre fecha, revisión Git, entorno, perfil, resultado (aprobada/fallida/no ejecutada) y evidencia anonimizada. Las comprobaciones de correo real y restauración en producción requieren autorización separada. No se presupone que los tests publicados hayan sido ejecutados.
