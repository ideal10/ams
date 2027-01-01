# Treasury: ICA (industria y comercio)

ICA is the municipal tax on industrial, commercial and service activities.
Until a tenant turns on the `ica-tax` feature, ICA lives in Financiero and
AMS only relays eCollect payments of Financiero liquidations. With the
feature on, AMS keeps the register, the returns, the slips and the ledger,
and sends the accounting to Financiero. Design and decisions:
[plans/ica-tax.md](plans/ica-tax.md); state of the work:
[plans/ica-tax-handoff.md](plans/ica-tax-handoff.md).

## Features it needs

| Feature | Why |
|---|---|
| `ica-tax` | Everything below. Off: every ICA route answers 404 and eCollect keeps reading Financiero. |
| `parties` | Taxpayers are parties (`App\Office\Models\Parties\Party`). |
| `treasury-ledger` | Returns are charged to and paid from the taxpayer's ledger account. |
| `counter-restyle` | The Counter pages render in Tailwind; off, in Bootstrap. Same page names. |

Registering a party and every ICA posting also need a Financiero that takes them
(capabilities `terceros` and `ica_tax_posting`, see [financiero-bridge.md](financiero-bridge.md)).
Until then no new party is registered, and the postings wait in the posting log.

## Pieces

- **Engine** (`App\Office\Calculators\Treasury\IcaTax`): `IcaDeclarationEngine`
  computes lines 8-40 of the annual or advance form from dated, configurable
  concepts, plus sanctions, discounts and interest. `WithholdingInput` covers
  ReteICA returns (taxable base, withheld, sanctions, interest; line 38
  rounded to the thousand).
- **Services** (`App\Office\Services\Treasury\IcaTax`):
  - `TaxpayerRegistration`: the register (RIT), shared by the Office and the
    Counter's registration requests.
  - `IcaFilingService` (with `IcaPrefill` for lines 27, 28, 29 and 32): draft,
    update, preview, file, correct and void. Filing
    numbers the return, gives it a public `verification_code`, charges the
    ledger and queues the accrual posting in one transaction.
  - `PaymentSlipService`: numbered slips with daily interest up to their
    expiry, and payments in ET art. 804 order.
  - `SimpleRegimeTransfers`: SIMPLE taxpayers pay through DIAN; AMS
    records the transfers and does not file for them.
  - `IcaPortal`: Counter representations, access codes, registration requests,
    and signing.
  - `IcaDocuments`: the declaration and slip PDFs. The slip carries the GS1-128
    barcode with the ICA service code, and the declaration a QR code to
    `counter.ica.verify`.
  - `EcollectIcaSlipLookup`: eCollect query and payment of AMS slips.
  - `Import\LegacyIcaImporter`: run by `dfu:ica-tax`.
- **Office** (`office.treasury.ica_*`): settings, taxpayers, declarations,
  slips, SIMPLE transfers, portal requests and access codes, and reports
  (non-filers, returns that still owe, income by activity).
- **Counter** (`counter.ica.*`, under `/industria-comercio`): see below.

## What a return charges

`DeclarationCharges` turns the lines of a return into the charges of the
ledger and the components of its voucher, both from the same figures:

- The components and the rounding add up to line 40 less the balance in favor
  (line 34). A return that does not add up, or has a line with an amount and no
  concept to book it, is refused when it is filed
  (`exceptions.office.ica_tax.does_not_add_up`) and stays a draft.
- Credits (withholdings, advances, discounts, rounding down) lower the charges
  in order. What is left of them is the balance in favor: nothing is charged,
  and the voucher still books every line.
- The voluntary payment (line 39) is charged in full, in whole pesos (cents are
  rounded up); line 38 is always in thousands. So a slip is charged, collected
  and booked for the same amount.
- A correction charges and books only the difference with the version it
  replaces, in either direction. The open slips of that version are voided.
- The importer keeps a return of Financiero that does not add up, with a warning.

Every date of a return, a slip or a payment is a day in Colombia
(`App\Office\Support\LocalDate`; `today()` of
`resources/js/shared/formatting/dates.ts` in the browser). A return is overdue,
and a slip expired, from the day after its date.

## What is sent to Financiero

Every message goes to `POST /api/ica-tax-posting` and waits for its
`ica_tax_posting` capability.

| In AMS | Operation | In Financiero |
|---|---|---|
| A return is filed | `accrual` | Type 3 voucher |
| A correction is filed | `adjustment` | Type 3 voucher of the difference |
| A return is voided | `void` | Its reversal |
| A slip is paid | `receipt` | Cash receipt, its type 5 voucher and its budget lines |
| The payment of a slip is undone | `void` | The receipt and its voucher are annulled; the budget lines stay |

`Deshacer pago`, on the page of the return, undoes a payment staff recorded by
mistake (`PaymentSlipService::undoPayment`, with the permission to record
payments). Its ledger movements are reversed and the slip is open again, or
voided when its return was replaced or has another open slip. Paid again, it is
booked in its next cycle (`ica_tax_payment_slip:{id}:voucher:{cycle}`). A
payment made online or imported is not undone from AMS.

Returns and slips are part of the daily comparison with Financiero (see
[financiero-bridge.md](financiero-bridge.md)). A concept without a Financiero
code is refused there: an accountant has to name one for lines 26, 28 and 32.

## Counter portal

A `CounterUser`'s self-declared identification number proves nothing. A user
acts for a taxpayer only through an `ica_tax_representations` row, which is
created in one of two ways:

1. **Access code.** Staff generate one on the taxpayer's page. It is shown
   once, stored hashed, valid 1-90 days, and generating a new one retires the
   earlier one. It is spent on first use and locks after 5 wrong tries. Every
   failure gives the same message, so the form does not reveal which
   taxpayers exist.
2. **Registration request.** A citizen asks to register a new taxpayer.
   Staff approve it, setting the withholding-agent flags (the citizen cannot),
   or reject it with a note. When the party already exists, its data is never
   taken from the request.

Every taxpayer-scoped route answers 404 without an active representation.
Drafts typed at the Office stay hidden.

A return is filed by **signing**. The user re-types the password and accepts
the statement. AMS stores the signer, role, IP, user agent and a sha256 of
the return's lines (`ica_tax_declaration_signatures`). After that the user
issues a slip, which runs to the end of the month, and pays it at a bank or
through eCollect.

`/industria-comercio/verificar/{code}` is public. It shows the return's
number, year, total and status, with the taxpayer's name and identification
masked.

Rate limits: link 5/min, sign 5/min, registration 5/min, store and update
20/min, preview 60/min, slips 10/min, PDFs and verification 30/min. Counter
sign-in allows 5/min per e-mail and IP and 20/min per IP.

## Import

```
vendor/bin/sail artisan dfu:ica-tax --tenant=<id> --dry-run --report=storage/app/ica.json
vendor/bin/sail artisan dfu:ica-tax --tenant=<id>
vendor/bin/sail artisan dfu:ica-tax --tenant=<id> --verify
```

The command needs `parties` and `treasury-ledger`. It is idempotent, keyed by
`legacy_id`. It imports:

- the catalogs, register and returns (every version, with the newest in
  force);
- withholding returns;
- receipts, as paid slips without a number;
- the ledger, without queueing any Financiero posting, since Financiero
  already booked it.

Imported interest is frozen. Exit code 2 means it finished with warnings.

## Tests

`tests/Office/Unit/IcaTax`, `tests/Office/Feature/IcaTax` (including
`IcaTaxFlagsOffTest`), `tests/Counter/Feature/IcaTax`, and Financiero's
`tests/Unit/Modules/Tesoreria/IndustriaComercio`.

- `IcaReturnsAddUpTest` files and books cases worked out by hand and thousands
  of made-up returns (`GeneratesIcaReturns`), with balances in favor and
  corrections. `BRIDGE_TEST_SEED` tries others.
- `tests/Bridge/IcaTaxTest` (`just test-bridge`) books returns, corrections,
  voids and slips in the real Financiero.
