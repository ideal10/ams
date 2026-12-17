# Legacy ICA: feature inventory and behaviour spec

> Produced on 2026-12-17 by reading Financiero `origin/master` at `ca663f521`. Nothing here was checked against a database: parameter rows and data volumes are unknown. Part of the plan in [ica-tax.md](ica-tax.md).


**Scope and evidence**
- All file:line references are to `origin/master` (ca663f521) unless marked [main], relative to `financiero/`.
- **[V]** = read in the code. **[I]** = inferred. I had no database access, so parameter rows and data volumes are unknown.
- There is no `.sql` dump. The best DDL is the test schema in [main] `tests/Unit/Treasury/CashReceipt/CashReceiptTables.php:42-62`.

**`main` vs `origin/master`** [V for the files sampled]
- In `teso-industria.php` the formulas are unchanged. `main` adds float casts, `App\LegacyRound::halfUp`, a transaction, and vouchers written through `VoucherStore`.
- Cash receipts are rewritten in [main] `app/Treasury/CashReceipt/*`. `IndustryAndCommercePosting.php` has a docblock listing the legacy quirks it keeps on purpose.

## 1. Declaration (`teso-industria.php`)

### Header
| Field | Values |
|---|---|
| `tipo_documento` | 201 create, 401 reverse |
| `tpcalculo` | 1 automatic, 2 manual (:482-489) |
| `tipo_impuesto` | 01 commercial, 02 industrial, 03 services (:493-503). One per declaration, even with mixed CIIU codes |
| `tipomov` | 2 payment only, 3 correction (adds a free-text number), 4 closure, 5 prior year, 6 initial (:618-631) |
| `ncuotas` | 1-12 |
| Others | `ageliquida` (free text), consortium flag, autonomous-trust flag, number of establishments (typed) |

- The type changes no calculation. A correction does not link to or replace the original. [V]
- The declaration is annual only. There is no bimonthly period, due-date calendar, or uniqueness check per taxpayer and year. [V]

### Form lines
`R(x) = round(ceil(x)/1000, 0)*1000`, i.e. nearest thousand, half up.

| Line | Formula / behaviour |
|---|---|
| 8, 9 | Income nationwide; income outside the municipality (one total, no breakdown) |
| 10 | 8 − 9 (:659) |
| 11-15 | Returns; exports; fixed assets; excluded/non-subject; exempt by Acuerdo. All typed |
| 16 | (8−9) − (11+12+13+14+15) (:682) |
| Activity | `tarifa/1000*ingreso`, with R() only if `actreondeoica='S'` (:734-738) |
| 17 | Sum of activities. A mismatch between activity income and line 16 only turns the cell red (:822-828); saving is not blocked |
| 18, 19 | Installed kW (informative); Ley 56/1981 tax, typed |
| 20 | Auto: `R(17+19)`; if ≤ `tmindustria`, it becomes `tmindustria` (:851-857). Manual: typed, no floor |
| 21 Avisos | Auto: `R(pct*L20/100)`, pct from `tesoingresos_ica_det` concept 05; 0 if "Sin Avisos" (:872-881) |
| 22 | Additional financial units, typed |
| 23 Bomberil | Auto: `R(pct*L20/100)`, concept 06; own manual switch `acbom` (:882-889) |
| 24 | Security surcharge, typed |
| 25 | 20+21+23+22+24 (:944) |
| 26-29 | Exemption on tax; withholdings; self-withholdings; prior-year advance. All typed |
| 30 | Next-year advance, typed; no percentage parameter |
| 31 | Sanctions: sum of the sanctions tab, or manual (`sambom`) |
| 32 | Prior favour balance, typed |
| 33 / 35 | `S = 25−26−27−28−29+30+31−32`; if S ≥ 0, both = S (:1023-1030) |
| 34 | If S < 0, S is stored **as a negative number** |
| 36a/b/c | L20, L21, L23 × `id36p`/100, each gated by `desindustria/desavisos/desbomberil` (:1048-1091) |
| 36 | a+b+c (:1109) |
| 37a/b/c | L20, L21, L23 × `id37p`/100, gated by `intindustria/intavisos/intbomberil` (:1117-1158) |
| 37 | a+b+c; in auto mode with 0%, the amount is typed (:1179-1187) |
| 38 | `round(35−36+37, −3)`, half up (:1195). No clamp at zero |
| 39 | Voluntary payment, typed |
| 40 | 38+39. Stored as `tesoindustria.valortotal` |

### What is not there [V]
- **Interest:** one flat percentage typed by the clerk. `tesotasainteres` is not read by this screen; the uses I found are property tax. No daily or monthly accrual.
- **Discounts:** a typed percentage. I found no date-based table, and `tesodescuentoindustria` does not exist in the repo.
- **Sanctions:** chosen from `tesosanciones`, but the amount is typed. The percentage calculation is commented out (:1241). No minimum sanction or UVT logic.
- **Prefill:** withholdings, prior advance, prior favour balance and RIT activities are never looked up.

### Hardcoding
- The bomberil label cites "Ac 018 de Dic/2016, articulo No. 75" (:929).

### Related screens
- `teso-industriaver.php`: read-only, except that it updates `tipoIngreso` (:919).
- `teso-buscaindustria.php`: list, Excel and annulment. Without both dates it shows the current year only (:193-230).
- `teso-industria_historial.php`: **live**, in the menu (`Librerias/services/Navegacion/Utiles/Variables.php:1862`).
  - The clerk types the number; only dates before 2026-01-01 are accepted (:1232).
  - It saves `estado='H'` and no voucher.
- `teso-industriaver-regrabar.php`: old re-poster, linked only from `teso-actualizardocs.php:135`.
- `teso-industria1.php`, `teso-industriacub.php`, `teso-industria_fijo.php`: no inbound links or code-menu entries, so dead [I]. The DB `opciones` menu could still list them.

## 2. Taxpayer registration

**Current RIT** (`teso-inscripcionIndustria*.php` + `tesoreria/inscripcion_industria/*`)
- **Header:** registration dates, matrícula type (1 común, 2 simple), mercantile matrícula, fiscal reviewer.
- **Flags:** gran contribuyente, alumbrado, retenedor, autorretenedor, temporal.
- **Representatives:** Principal, Suplente, Poseedor.
- **Activities:** Principal or Secundaria with a date. They belong to the **taxpayer, not the establishment**; at least one Principal is required.
- **Establishments:** name, address, phone, email, employees, assets, opening date.
- **Attachments:** four PDFs (form, ID, RUT, Cámara de Comercio).
- **Duplicates:** rejected only against another active registration (`crear.php:93`).
- **Edit:** deletes and reinserts activities, representatives and establishments (`editar.php:284-310`), so there is no history.
- **Cancellation (`N`):** needs a non-annulled declaration for every year from the *novelty* year to now. It does not check payment (:190-220).
- **Hardcoded bypass:** NIT 800098205 with a novelty before 2026 (:173-189).
- **Outputs:** registration form PDF, registration/cancellation certificate PDF, Excel.

**"Base industria"** (`teso-baseindustria.php`, `teso-editarbaseindustria.php`, search, list) is the previous taxpayer register, not a tax base.
- It writes the same tables with other keys and is absent from the code menu.
- Establishments and activities can be toggled S/N individually.
- The "Cancelar matrícula / Cambio de propietario" form saves nothing: the save block is commented out (`teso-editarbaseindustria.php:1106-1154`).
- `pdfcertificacionica.php` and `pdfcertificacionica2.php` are **registration** certificates printed from this screen, not withholding certificates.

## 3. ReteICA (`Controladores/Tesoreria/Ica/Retenciones.php`, `Modelos/Tesoreria/Ica/RetencionesModel.php`)

- Records what a withholding agent remits. Periods: monthly, bimonthly, quarterly, half-yearly.
- Header: value, sanctions, interest, bank, year, concept. Detail: withheld taxpayer + value only. **No base, rate or CIIU.**
- Detail total below header value only warns (`assets/js/Tesoreria/Ica/retenciones.js:270-276`).
- **Voucher type 43:** debit bank; credit concept 00 (sanctions), P16 (interest), P11 (each taxpayer).
- **Budget:** one `tesoindustriaretencione_ppto` row for the header value, concept P11 of income 04. Sanctions and interest get no budget row.
- Voucher and budget are written only when the date's year is after 2025, and never for hardcoded user `1006904554` (:122-143).
- Annulment sets `N`, zeroes the voucher header state, and deletes voucher lines and budget.
- It does not feed line 27, and I found no withholding certificate.
- Withholding by the municipality on its own payments is separate: `tesoretenciones` with destination `M`, reported by "Declaración de Retenciones".
- **Exógena 1481** (`teso-exogena1481.php:110`): paid declarations of the previous year.
  - `GROUP BY tercero` keeps one activity per taxpayer.
  - Establishments is fixed at 1; outside income and deductions at 0 (:167-180).

## 4. Payment, reversal, states

**Cash receipt** (`teso-recibocaja.php`, `tiporec=2`, voucher type 5)
- Installment value = `valortotal/ncuotas`. No partial amounts and no interest recalculation.
- `cuotas = pagos+1`. When it equals `ncuotas`, the state becomes `P`; otherwise only `pagos` moves (:2189-2194).

Cascade (:2279-2307):
```
net      = 30 − 27 − 29 − 32 − 26 − 28
ica      = L20 + L39 − desc_ica + min(net,0)
sanc     = L31 + min(ica,0)
avisos   = L21 + int_avisos − desc_avisos + min(sanc,0)
bomberil = L23 + int_bomberil − desc_bomberil + min(avisos,0)
```
- These four are divided by `ncuotas`. The advance (P12) and ICA interest (P16) are not.
- The difference is absorbed into `CUENTA_MILES` with no limit (:2670-2689).

**AMS API**
- `GET api/ica-pending-liquidations.php` lists the next installment due.
- `POST api/ica-electronic-payment-voucher.php` is idempotent through `ams_ica_payment_vouchers`.
- `ContabilidadIcaShared.php` divides every component, refuses negative components, and tolerates at most $1 of difference. **It is the best reference for the rewrite.**
- It has no lines for 22 and 24, so declarations using them should fail its reconciliation. [I]

**States of `tesoindustria.estado`**
| State | Meaning |
|---|---|
| S | Open |
| P | Paid |
| N | Annulled |
| R | Reversed |
| H | Historical |

**Two reversal paths**
1. In-screen 401 (`teso-industria.php:1990-2050`): inserts a second row with `tipo_mov='401'`. Its picker does not check for receipts.
2. `ReversionLiquidacionIca` (in the menu): no 401 row.
   - Sets `fecha_reversion` and `concepto_reversion`, and writes voucher 2003.
   - Lists only liquidations without active receipts.
   - Across years, it sends lines that were credits on class 2/4/5 accounts to the DEFICIT account (:150-155).

**Annulment**
- A liquidation in state `S` can be annulled with no check for installments already paid (`teso-buscaindustria.php:175-187`).
- Annulling a receipt sets the liquidation back to `S` without decreasing `pagos` (`teso-anularecibocaja.php:326-329`, `teso-buscarecibocaja.php:213`).

## 5. Accounting and budget

Concepts come from `tesoingresos_ica_det`; accounts from `conceptoscontables_det` (modulo 4, tipo C, latest `fechainicial`).

| Code | Meaning | Code | Meaning |
|---|---|---|---|
| 00 | Sanctions | P12 | Current advance |
| 04 | ICA, voluntary payment | P13 | Prior advance |
| 05 | Avisos | P14 / P15 / P10 | Discount ICA / avisos / bomberil |
| 06 | Bomberil | P16 / P17 / P04 | Interest ICA / avisos / bomberil |
| P11 | Withholdings | | |

- **Liquidation:** voucher type 3 (accrual).
- **Receipt budget:** `pptorecibocajappto`, by the percentages in `tesoingresos_ica_presupuesto`. Fallback is the account in `tesoingresos_ica_det`, section 16.
- **Re-posting tools:**
  - `cont-industriaver-reflejar.php`, `cont-recibocaja-reflejar.php`
  - `cont-reflejarRetencionIca.php`, `presu-reflejarrecibosmasivoica.php`
- The type-3 re-poster and the bulk budget tool use different rules from the original screens, so re-posted entries can differ.

## 6. Reports

- ICA by activity: receipts in a date range.
- Liquidation list and Excel; RIT list and Excel; old-register list.
- ReteICA vs budget (`adm-comparacion-retencionica-presupuesto.php`) and vs accounting (`cont-comparacion-retencionica-contabilidad.php`).
- Liquidations without receipt (`LiquidacionesSinRecaudoModel`).
- **Not found** by text search: omissions, emplazamientos, ICA arrears portfolio, cobro coactivo.

## 7. Tables

**DDL known ([main] tests or migrations)**
- `tesoindustria`, PK (id_industria, tipo_mov):
  - fecha, vigencia, ageliquidado, tipo, tercero, valortotal, estado, ncuotas, pagos
  - numcorreccion, consorciounion, actividadespat, nestablecimientos
  - tipo_mov (201/401), tipcalculo (1/2), tipoingreso (01/02/03), fecha_reversion, concepto_reversion
- `tesoindustria_det`, PK (id_industria, estado):
  - industria (L20), avisos (21), bomberil (23), retenciones (27), sanciones (31), intereses (old), valortotal (33), totalpagar (40), estado
  - antivigant (29), antivigact (30), saldofavor (34), vadescuento (36p), valordescuento (old)
  - formulario_id22, 24, 25, 26, 28, 32, 36, 36a-c, 37, 37a-c, 37p (**tinyint**), 38, 39
- `tesoingresos_ica`, `_det`, `_presupuesto`.
- `tesoreciboscaja` (`id_recaudo` → id_industria when tipo=2), `tesoreciboscaja_det`, `pptorecibocajappto`.
- `tesoparametros`: tmindustria, des*/int* flags, actreondeoica.
- `tesoindustriaretenciones_cab`, `tesoindustriaretencione_ppto`.

**Columns known only from SQL statements**
- `tesoindustria_gra`: idgravable, id_industria, formulario_id08-19, estado
- `tesoindustria_ciiu`: id_industria, codigociiu, tarifa, ingreso, valor, estado, id, vigencia
- `tesoindustria_san`: idsanciones, id_industria, ddescuentos (sanction id), dndescuentos (name), dporcentajes, ddesvalores, estado
- `tesoindustriaretenciones_det`: id_cab, tercero, valor, estado
- `tesorepresentantelegal` (the taxpayer):
  - id, cedulanit, fecha, estado, nom_comercial, matricula, fecha_matricula, fecha_inicio, fecha_novedad, tipo_matricula
  - fiscal_tipo_documento, fiscal_documento, fiscal_nombre
  - estado_temporal, _retenedor, _autoretenedor, _gran, _alumbrado
- `tesorepresentantesecundario`: representante_id, cedulanit, tipo, estado
- `tesorepresentantearchivos`: representante_id, ruta_inscripcion, ruta_documento, ruta_rut, ruta_comercio
- `tesoestablecimiento`: id, representante_id, cedulanit, matricula, fechamatricula, razonsocial, direccion, fechainicio, local, telefono, correo, valoractivos, empleados, estado
- `tesoestablecimientociiu`: id, idrepresentantelegal, ciiu, tipo, fecha, matricula, estado
- `codigosciiu`: id, codigo, nombre, porcentaje (per mil), division, grupo, version, seccion
- `tesosanciones`: id_sancion, nombre, cuentacontable, cuentapptal, porcentaje, estado

No foreign keys appear in the DDL I saw. Parties link by `terceros.cedulanit`.

**Settings screens**
- `teso-parametrosteso.php`, ICA tab (:469-565): flags and rounding. The minimum is on the general tab.
- `teso-buscaactividades.php`: edits rates for the latest CIIU version. `teso-importaciiu.php` imports a version with rates at 0.
- `teso-buscasanciones.php`.
- `teso-buscaIngresosIca.php`, `teso-editaIngresosIca.php`: income concepts, plus the avisos and bomberil percentages.
- I found no screen that writes `tesoingresos_ica_presupuesto`.

## 8. Bugs and quirks [V unless noted]

**Calculation**
1. The minimum applies in auto mode even with zero income.
2. "Sin Avisos" plus the minimum inflates the voucher's ICA by avisos + L19 (:1356-1359), while the declaration keeps L20.
3. Removing the last sanction leaves the old line 31 (:1316, :1340).
4. Interest flags `NNS` zero `id36b` instead of `id37b` (:1152).
5. Discounts and interest use the L20 posted by the previous page render, so the screen lags one refresh.
6. `OR codigo='04' AND vigencia=…` without parentheses (:869, :1564) reads every year of the chosen type; the last row wins.

**Accounting**

7. **P13B** (:1786): the switch expects `P13B`, while the re-poster expects `P13` (where the block is commented out). A row coded `P13` posts nothing; `P13B` posts a debit with no matching credit.
8. Lines 22, 24, 26, 28 and 32 are never posted at liquidation.
9. **P12 sign flip:** debit on creation (:1777), credit in the re-poster (:961).
10. The re-poster reads column 18 (`formulario_id26`, exemption) as "seguridad" and **adds** it (`cont-industriaver-reflejar.php:217`, :632).
11. The voucher header is written with equal debit and credit whatever the lines add up to.
12. Concepts are read without DISTINCT, so one configured under both the chosen type and 04 posts twice.
13. The 401 reversal writes lines as `2003 N` but with `tipo_comp='2010'` (:2026).

**Receipts**

14. `UPDATE tesoreciboscaja SET id_comp` by `id_recaudo` overwrites earlier installments' voucher links (:2187).
15. After annulling the final receipt, `pagos+1` exceeds `ncuotas`, so a new payment never sets `P`.
16. Discount flags are read from a query that does not return them (:2201), so percentage-only discounts are ignored.

**Registration and lists**

17. New registrations save the matrícula and start dates as the **registration date** (`crear.php:83-84`).
18. The "Autoretención" column shows line 32, not 28 (`teso-buscaindustria.php:220`).
19. State `R` has no case in that list.
20. The reversal search uses `= '%x%'`, so it finds nothing.
21. IDs come from MAX+1, and `origin/master` saves a declaration without a transaction.

### Cannot be migrated reliably
- **Interest and discounts:** no rate, days or due date stored. `id37p` loses its decimals.
- **Corrections:** no link to the original declaration.
- **Out-of-municipality income:** no breakdown.
- **Registration dates:** affected by bug 17 unless edited later.
- **Establishments:** two key schemes (`representante_id` vs `matricula`/`cedulanit`), and activities are not tied to an establishment in the new RIT.
- **`pagos`:** rebuild it from active receipts.
- **Receipt-to-voucher links:** rebuild by voucher type 5 + receipt number, not `id_comp`.
- **Vouchers:** import as history; do not recompute them from declarations.
- **Older declarations:** the dead screens did not write `tesoindustria_gra` or the `formulario_*` columns, so lines 8-19 may be missing. [I]

### Check in each tenant database before designing
- Rows and years in `tesoingresos_ica_det`, especially P13 vs P13B, duplicates and empty `vigencia`. The editor inserts without `vigencia` (`teso-editaIngresosIca.php:1263`, :1298).
- Counts of `tesoindustria` by `estado`, `tipo_mov` and `tipo`.
- Whether `opciones` still exposes the old screens.