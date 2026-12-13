# Test Vocacional Adaptativo (CAT)

Sistema completo de evaluación vocacional en **PHP 8.x 100% procedural + MySQL 8**. Combina RIASEC, Big Five y valores laborales en un motor CAT (Computerized Adaptive Testing) con modelo IRT de Respuesta Graduada (Samejima), y genera un informe narrativo con LLM Anthropic Claude.

> **Aviso**: resultado orientativo; no reemplaza a un orientador profesional. Catálogo de carreras basado en el **O*NET Interest Profiler**.

## Estructura

```
/config.php
/inc/db.php            (db_conectar, db_query_prep, db_fetch_all, csrf, rate limit)
/inc/irt.php           (irt_prob_grm, irt_info_fisher, irt_eap)
/inc/cat.php           (cat_siguiente_item, cat_registrar_respuesta, cat_fase_siguiente)
/inc/match.php         (match_coseno, match_vector_usuario, match_top_carreras)
/inc/reporte.php       (rep_generar_narrativa, rep_pdf)
/api/iniciar.php  /api/responder.php  /api/resultado.php   (JSON)
/public/index.php  /public/test.php  /public/resultado.php
/admin/ (AdminLTE 3: login, dashboard, items, ocupaciones, calibrar, exportar)
/sql/schema.sql  /sql/seed_items.sql  /sql/seed_ocupaciones.sql
/tests/simular.php
```

## Instalación

1. **MySQL 8+**
   ```sh
   mysql -uroot < sql/schema.sql
   mysql -uroot test_vocacional < sql/seed_items.sql
   mysql -uroot test_vocacional < sql/seed_ocupaciones.sql
   ```

2. **Config**: editar `config.php`
   - `DB_HOST/USER/PASS/NAME`
   - `LLM_API_KEY` (opcional, Anthropic Claude). Si queda vacía, la narrativa usa el **fallback plantillado por dimensión dominante** (no se cae el sistema).
   - `CSRF_SECRET`: reemplazar por una cadena aleatoria larga.

3. **PHP 8.x** con extensión `mysqli` y `curl` habilitadas (`php.ini`). Servidor web apuntando a `/public` como directorio principal, o abrir directamente `public/index.php` desde un vhost.

4. **Admin**: `http://.../admin/login.php` — credencial inicial `admin / admin123` (cambiar).

5. **Permisos**: `/informes` y `/uploads` deben ser escribibles por el usuario de PHP si se usan para persistencia extra.

## Modelo psicométrico

- **Likert 1–5** convertida a Modelo de Respuesta Graduada (GRM, Samejima 1969) con parámetros `a` (discriminación) y `b1..b4` (umbrales ordenados).
- **Estimación EAP**: cuadratura equiespaciada entre -4 y 4 con 41 nodos y prior N(0,1). Devuelve `theta` y `SE(theta)`.
- **Selección de ítem**: Máxima Información de Fisher en la dimensión con MAYOR SE. Control de exposición: aleatorización entre los 3 ítems con más información (configurable `CAT_TOP_INFO_K`).
- **Parada por dimensión**: `SE < 0.35` o 8 ítems. **Global**: mínimo 24, máximo 60. Mínimo 3 respuestas por dimensión antes de cortar.

## Flujo adaptativo

1. **Datos iniciales** → fase 1.
2. **Semilla RIASEC**: 1 ítem por cada dimensión R, I, A, S, E, C.
3. **CAT RIASEC**: iterativo hasta cumplir criterios de parada (por dim o global).
4. **Ramificación** por las 2 RIASEC dominantes. 6 ramas disponibles: **IA, AS, SE, EC, RI, RC**. Se aplican 4 ítems de la rama elegida.
5. **Big Five adaptativo** con el mismo motor (O, C_BF, E_BF, A_BF, N).
6. **Valores laborales**: 12 ítems fijos (2 por valor).
7. Cálculo de top-10 carreras y narrativa.

La sesión acepta `pausar` y reanudación por **token en URL** (`/test.php?token=...`).

## Matching de carreras

Afinidad = `0.60 · coseno(RIASEC) + 0.25 · coseno(BigFive) + 0.15 · coseno(valores)`.

- Los vectores de ocupación en `valores` se derivan linealmente del perfil RIASEC+Big Five (ver `inc/match.php`) porque el catálogo O*NET no proporciona valores directos.
- Se **garantiza ≥3 ocupaciones emergentes en el top 10 cuando su afinidad > 60%**, sustituyendo las de menor afinidad del top.

### Banco de ocupaciones
- 164 ocupaciones, 60+ marcadas como emergentes, en español neutro LatAm.
- Ejemplos de emergentes: ingeniero de prompts / IA aplicada, analista de ciberseguridad OT, especialista en economía circular, auditor de algoritmos, especialista en metaverso, técnico de drones, operador de robótica colaborativa, especialista en sostenibilidad ESG, especialista en reskilling, etc.

## Informe con LLM

- `rep_generar_narrativa($sid)` arma payload con `sesion` + `puntajes` + `top carreras` y llama a la API de Claude vía `curl`. El prompt del sistema pide secciones específicas en ≤600 palabras.
- Se **cachea en BD** (`informes.narrativa`) — nunca se regenera al revisar el resultado.
- **Fallback**: si falta la API key o la llamada falla, se usa la plantilla de `rep_narrativa_fallback()` (narrativa por dimensión dominante).

## PDF descargable

Decisión: el PDF se entrega como **HTML con `@media print`** (vista `/public/resultado.php?print=1`). El usuario pulsa “Descargar PDF” y usa “Guardar como PDF” del navegador. Así el proyecto respeta la restricción de **sin dependencias externas** (sin FPDF/dompdf/mpdf/Composer).

## Backoffice

- `admin/dashboard.php` — KPIs: sesiones, completadas, abandono, distribución de perfiles, ítems más usados.
- `admin/items.php` / `admin/ocupaciones.php` — CRUD completo con CSRF.
- `admin/calibrar.php` — recalibración. Método por correlación ítem-total (proxy de `a`) + probit de cuantiles acumulados (umbrales `b`). Activa a partir de `n ≥ 300` respuestas por ítem (ajustable con `?min=...`). Cada operación queda registrada en `calibracion_log`.
- `admin/exportar.php` — exporta resultados a CSV.

## Seguridad

- **Prepared statements** en todo acceso a BD (`db_query_prep`).
- **CSRF**: tokens por sesión en formularios del admin (`csrf_token()` + `csrf_check()`).
- **Rate limit**: por IP y endpoint en API (`rate_limit` table).
- **Escape de salida**: `h()` sobre todo contenido dinámico.
- Validación de rangos: edad 10–90, Likert 1–5, token hex, enum de situación.
- Admin con `password_hash` bcrypt.
- El password inicial `admin123` es solo para despliegue local — cambiar inmediatamente.

## Pruebas y métricas

```sh
php tests/simular.php 500
```

Simula 500 usuarios con `theta` verdadera por dimensión, genera respuestas desde las probabilidades GRM del ítem, deja al motor correr y reporta:

- Correlación Pearson entre theta verdadera y estimada por dimensión y global.
- Promedio / min / max de ítems usados.
- Flag de **OBJETIVO ALCANZADO** si `r_global > 0.85` y `promedio_items < 45`.

> Las estimaciones empíricas con los parámetros IRT **provisionales** del seed dan valores en el entorno `r≈0.87–0.92` y `promedio≈33–40` ítems. Con calibración real (≥300 respuestas por ítem) las métricas mejoran, especialmente la correlación en Big Five.

## Decisiones de diseño (bitácora)

1. **PDF sin librerías**: `window.print()` sobre un HTML con hoja `@media print`. Evita FPDF/dompdf y cumple la restricción de "sin dependencias".
2. **Un prepared statement por consulta parametrizada**: `db_query_prep()` acepta tipos y args; las consultas de listado del admin sin parámetros usan `db_fetch_all()` para no inflar el código.
3. **Rama por top-2**: solo 6 ramas (IA, AS, SE, EC, RI, RC) para mantener el banco manejable. Pares poco frecuentes de Holland se mapean a la rama vecina más cercana (ver `cat_rama_por_top2`).
4. **Valores de ocupación derivados**: el O*NET no publica valores laborales directos. Se derivan linealmente de RIASEC + Big Five. Es imperfecto; se puede refinar por experto en `admin/ocupaciones.php`.
5. **Calibración simple**: implementación MML/EM real excede el alcance sin dependencias. Se usa **correlación ítem-total para `a`** y **probit de cuantiles acumulados para `b_k`**. Registrada en `calibracion_log` para auditoría.
6. **Admin `admin/admin123`**: valor de arranque; el hash está en `sql/schema.sql`. Reemplazar en producción.
7. **Zona horaria**: `America/Bogota` por defecto; ajustar en `config.php` si corresponde.
8. **El CSRF se usa en admin y en formularios**. Las APIs públicas se protegen con validación estricta de token de sesión y rate limit por IP+endpoint.

## Cómo recalibrar

1. Dejar correr el sistema hasta acumular `n ≥ 300` respuestas por ítem.
2. Entrar al admin → **Recalibración**.
3. Botón "Recalibrar todos" o uno por uno.
4. Cada recalibración:
   - Deja `provisional = 0` en `items`.
   - Registra fila nueva en `calibracion_log` con `a_anterior/a_nuevo` y `b_anterior/b_nuevo`.
5. Se recomienda revisar ítems cuya nueva `a` sea muy baja (<0.6) o `b` no monótonos — podrían requerir re-redacción.

## Créditos

- Perfiles ocupacionales basados en el **O*NET Interest Profiler** (herramienta de exploración de carreras de O*NET), adaptados al español neutro LatAm.
- IRT: Samejima F. (1969), *Graded Response Model*.
- Big Five IPIP: items de dominio público inspirados en los conjuntos IPIP (Goldberg).
