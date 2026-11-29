# Validación automatizada 4.0 RC3

Ejecutar en una copia del repositorio con PHP CLI y las extensiones requeridas:

```bash
bash tests/validate.sh
```

El ejecutor comprueba sintaxis PHP y Bash, comprueba JavaScript si Node está instalado y ejecuta ocho suites PHP independientes con fixtures ficticios. Detecta salidas HTML inesperadas de fail() aunque PHP termine con código cero, y requiere al menos una aserción OK por suite. Los avisos de PHP hacen fallar la suite. No se utilizan credenciales de producción ni destinatarios reales. También ejecuta la prueba aislada de copia y recuperación de código. Las pruebas HTTP y de navegador se ejecutan por separado.

El actualizador invoca este ejecutor antes de detener servicios o copiar archivos. No omitirlo si falla. La integración continua ejecuta las mismas pruebas en Ubuntu 24.04 y, en un trabajo independiente, cinco suites HTTP con datos y correo simulados. Un tercer trabajo ejecuta las comprobaciones Chromium con Playwright. Un resultado verde no sustituye el protocolo de aceptación ni demuestra el estado del servidor real.

Evidencia histórica: la revisión 39db192fffad252bc6cc7d47860c31c837420bc1 superó ambos trabajos de [GitHub Actions](https://github.com/atreyu1968/Dualfp/actions/runs/46197504663), siete suites PHP y cinco HTTP. La revisión de cierre debe superar su propia ejecución. Pendientes: despliegue y aceptación en Ubuntu aislado, restauración probada y envío real autorizado. No declarar estable hasta completar dichas comprobaciones.

## Estabilización: regresión documental HTTP
La revisión de cierre RC3 56439ce7460a07973c79c2545888b6c2c01cdf65 superó [ambos trabajos CI](https://github.com/atreyu1968/Dualfp/actions/runs/46197662273). Se amplía la suite profiles_http con identificadores de documento válidos, descargas por perfil, acceso a archivos ajenos, versiones sustituidas, alteraciones y ausencia de archivos, acceso anónimo y revocación de sesiones tras cambiar la empresa o eliminar una cuenta. El resultado de esta ampliación se comprueba en su propia ejecución CI; no constituye prueba en producción.

## Estabilización E2: captación y renovación anual
E1 superó [ambos trabajos CI](https://github.com/atreyu1968/Dualfp/actions/runs/46197793357) en 4f5404889b0756025d34faa1d2860222680bcbb7. La suite prospecting_http se amplía con filtros de empresas históricas, nuevas y asignadas, autorización de cola, duplicidad de destinatario, formulario anual mediante token ficticio, detención de recordatorios y revisión administrativa sin alterar asignaciones ni plazas confirmadas. La entrega real y el procesamiento del trabajador no forman parte de esta ampliación.

## Estabilización E3: plazas y asignación del alumnado
E2 superó [ambos trabajos CI](https://github.com/atreyu1968/Dualfp/actions/runs/46198081248) en 785d5f48365922acaf25bc5c0371302e96a16839. Se amplía profiles_http con revisiones obtenidas del formulario real, guardado colectivo atómico, límites de ocupación, permisos de grupo, centro inexistente, restricciones territoriales, edición concurrente de cotutores y alternativas entre grupos con capacidad global pactada. Los escenarios usan exclusivamente datos ficticios. El resultado depende de la ejecución CI de esta revisión.

## Estabilización E4: calendario y recuperación
La ejecución E3 46198294185 pasó las suites PHP, pero falló en el guardado colectivo válido de profiles_http; se amplía la información de diagnóstico de la prueba sin reducir sus exigencias. E4 incorpora pruebas del patrón individual, exclusión de festivos, conservación de asistencias, recuperación pendiente y aprobada, duplicados y límites del curso. Se corrige la admisión de fechas fuera del curso para nuevas excepciones y recuperaciones, y se archivan propuestas pendientes al cambiar empresa o tutor para que no se reactiven al regresar. Pendiente resultado CI.

## Estabilización E5: convenios y portafirmas
La ejecución E4 46198486833 pasó PHP y se detuvo en HTTP porque el caso de prueba esperaba un objeto JSON al quitar el patrón individual, cuando PHP serializó la estructura vacía como lista. Se corrige el caso sin rebajar la exigencia. E3 sigue pendiente de reejecución completa. Se refuerza la comprobación de la huella previa del PDF al crear circuitos, aportar versiones y revisar candidatos. Se añaden pruebas HTTP de acceso a convenios propios y ajenos, visibilidad interna, portafirmas, alteración del original y cancelación. No se prueban certificados reales ni se certifica la validez jurídica de las firmas. Pendiente resultado CI.

## Estabilización E6: trabajador y navegación de retorno
La ejecución 46198628361 superó PHP y las nuevas comprobaciones de convenios, portafirmas y recuperación, pero reveló que go() concatenaba index.php con rutas ya generadas por panel_url(). Se normaliza el retorno local para evitar index.phpindex.php; se rechazan destinos externos y saltos de línea. Se añade una octava suite PHP que ejecuta el trabajador CLI con configuración aislada y correo simulado, incluyendo bloqueo, pausa, baja, ausencia de duplicados y detención de recordatorios. Pendiente validación CI; no acredita entregas reales de Resend.

## Estabilización E7: interfaz
La revisión 579c44398b4ca6cfa1ca469a91fabcc82dea0ae4 superó [las ocho suites PHP y cinco HTTP](https://github.com/atreyu1968/Dualfp/actions/runs/46199122099), incluyendo E3–E6. Se añade un trabajo Chromium/Playwright con perfiles ficticios, escritorio y ancho de móvil, control de foco, acordeón del menú, FAQ de la landing, calculadora de 300 horas y enlace de empleo. El menú móvil cerrado queda inerte y oculto; Escape devuelve el foco y existe una navegación básica sin JavaScript. No constituye una auditoría visual completa ni prueba en dispositivos físicos. Pendiente resultado CI de la revisión E7.

## Estabilización E8: actualización y recuperación
La revisión E7 cc4a807e82e2d51e46c2a96aaeb986e7d6a81492 superó PHP y HTTP; Chromium comprobó la landing y se detuvo en el acceso inicial. Se corrige el literal PHP de la contraseña ficticia en la configuración del navegador para evitar interpolación del hash bcrypt. Se añade prueba aislada de copia, comparación, extracción, corrupción y rollback de código sin sobreescribir datos nuevos. Se refuerza el actualizador con bloqueo y verificación previa de contenido, limpieza selectiva y publicación de metadatos antes de arrancar. Pendiente CI y prueba real en Ubuntu.

## Estabilización E9: cierre condicionado a aceptación
En [CI de E8](https://github.com/atreyu1968/Dualfp/actions/runs/46199527850), la revisión 8c5936baf6ad0f4fb1c8e3d02dbef461b29c2336 superó los trabajos local y HTTP, incluida la prueba de copia y recuperación. Chromium verificó la landing, acceso del administrador, enlace de empleo y acordeón; falló al invocar waitForFunction bajo CSP. Se sustituyen esas esperas por selectores de atributos DOM, sin modificar CSP. La revisión de cierre requiere su propia ejecución verde en los tres trabajos; la aceptación de Ubuntu, correo real y recuperación de producción permanece pendiente. Se incorpora --revision SHA_COMPLETO al actualizador para impedir que se despliegue inadvertidamente un main distinto del aprobado.

## Corrección de prospección web
Se solicitan fuentes de la herramienta web_search_call.action.sources además de citas de salida. Se exige búsqueda completada y URL exacta acreditada por el proveedor; no se consideran válidas URLs aportadas únicamente por el modelo. Se muestran diagnóstico y duración; progreso indeterminado en navegador y bloqueo de reenvío simultáneo. Pruebas ficticias de parser y demora/error HTTP sin consumir API. Pendiente CI y comprobación con el proveedor real.

## Corrección de bolsa de plazas
La revisión 2e916b53912bd23132e8c3c03c3775adab8d057f superó PHP y HTTP; Chromium comprobó que la prospección muestra actividad y bloquea reenvíos, pero falló una espera fija de 1,2 s del contador. Se sustituye por espera condicionada al valor visible. La bolsa excluye vínculos sin plazas, ofertas no aceptadas y completamente reorientadas sin compromisos, manteniendo ofertas positivas pendientes, confirmaciones y asignaciones incluso incoherentes para revisión. El filtro no borra datos y respeta curso, grupo y permisos. Se amplían pruebas HTTP con casos ficticios. Pendiente nueva CI.

## Corrección de HTTP 404 en prospección y verificación web
La propiedad DOM form.action quedaba ocultada por el campo oculto name=action del formulario, lo que podía enviar el POST a una ruta inválida y provocar HTTP 404 inmediato. Se usa getAttribute('action') y la URL del documento, restringiendo el destino al mismo origen. Se cambia la versión de app.js para invalidar caché. La prueba Chromium intercepta toda petición de prospección, comprueba la URL exacta y verifica tanto un error simulado como el retorno 303 sin repetir POST. No se utiliza una clave real. Pendiente CI y prueba real en Ubuntu.

## Planificador colectivo FEOE
Se añade previsualización server-side con revisión de datos, confirmación atómica, hasta seis tramos, plantillas por grupo, copia de patrón, excepciones de fechas y restauración del patrón común. El cálculo central de jornadas reconoce los tramos; conserva prioridad de cierres y excepciones. Pruebas PHP de cálculo y HTTP de permiso, no mutación previa, persistencia, asistencia conservada y revisión obsoleta. Pendiente CI y validación real de interfaz.

## Calidad y enriquecimiento del directorio
Se reorganiza la edición empresarial para evitar campos de localidad duplicados y conservar referencias antiguas. Revisión secuencial de hasta 20 fichas por lote, con progreso real, pausa y propuestas persistentes; se libera el bloqueo general durante la consulta. Identidad y localización contrastadas, campos ausentes únicamente, aprobación humana, control de concurrencia y registro de fuente. Se preserva ubicación estructurada en el alta manual y se filtra la ubicación de nuevas empresas investigadas por el catálogo. Las aprobaciones parciales conservan las propuestas restantes. La primera revisión 17731ec superó PHP, HTTP y Chromium; revisiones posteriores amplían pruebas y están pendientes de CI. No se ha ejecutado una consulta real a la API del usuario.

## Corrección de selección postal
El catálogo podía generar claves con espacios finales al convertir Cristianos (Los) en Los Cristianos. PHP recorta los campos POST, provocando rechazo de una opción legítima del desplegable. Se normalizan los nombres al cargar, presentar y guardar, se aceptan coincidencias normalizadas únicas y se mantienen las restricciones municipio/localidad/CP. La referencia antigua queda plegada. Pruebas aisladas con catálogo postal sintético, guardado HTTP y selección real mediante Chromium. Pendiente CI y comprobación con el catálogo de producción.

## Selección global de fichas y revisión mejorada
Prueba Chromium de selección global de 34 fichas, incluyendo las de la segunda página, y ejecución simulada de dos bloques sin consumir API; prueba HTTP de normalización local y filtros procesadas/no procesadas/todas. La consulta web conserva fuentes por campo y el diagnóstico, utiliza dirección y teléfono y admite referencias compatibles de una sola empresa. Las fichas revisadas con la versión anterior vuelven a estar pendientes del algoritmo nuevo. El modo local no equivale a una revisión web completa. Pendiente CI y comprobación con el catálogo y proveedor de producción.

## Aprobación de propuestas y alta obligatoria
Se añade selección global mediante casilla, selección de todos los campos de una propuesta y aprobación masiva de fichas seleccionadas previa comprobación expresa de fuentes. El servidor separa datos válidos de incompatibles y devuelve incidencias sin abandonar la pantalla. Las propuestas obsoletas se rechazan. El alta pública exige datos esenciales y la activación de nuevas cuentas empresariales obliga a completar los pendientes antes de acceder al portal. Pendiente CI y comprobación en producción.

## Prospección territorial
Ocho líneas iniciales, ampliaciones acotadas, verificaciones individuales y almacenamiento persistente. Pruebas de ámbito territorial, deduplicación, marcas relacionadas, presupuesto, permisos, preparación sin API, importación real con fuente, mapa y centro de trabajo, y navegador con respuestas simuladas. El límite cuenta peticiones, no euros; no se ha utilizado una API real. Pendiente CI definitiva.

## Comprobación práctica de contactos
En una investigación manual de asesorías de Los Cristianos se localizaron buzones departamentales publicados (jurídico, asesores, contabilidad general, asesoría consulting) que la lista anterior rechazaba. Se unifica la validación para prospección, revisión de fichas e importación; se mantiene la exclusión de buzones claramente nominativos. La búsqueda rápida tampoco permite importar sin teléfono y correo. Pruebas unitarias con datos ficticios. La prueba web manual no equivale a una ejecución real de la API configurada por el usuario.
