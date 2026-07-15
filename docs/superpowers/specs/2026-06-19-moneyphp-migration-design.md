# MoneyPHP Migration Design

**Date:** 2026-06-19  
**Branch:** feature/ui  
**Scope:** Models + Calculation layer (no frontend changes, no DB schema changes)

---

## Context

All monetary values in AMS are stored as `decimal(29,2)` in MariaDB and handled as raw PHP `float` throughout the stack. This exposes the calculation engine to IEEE 754 rounding errors during multi-step tax calculations (rate application, interest, discounts). The goal is to replace floats with MoneyPHP's `Money` type in models and calculators, providing exact integer arithmetic while keeping the DB schema and Vue frontend unchanged.

---

## Decisions

| Decision | Choice | Rationale |
|---|---|---|
| Internal representation | Integer centavos (×100) | Safety buffer for fractional-peso intermediate results |
| Scope | Models + Calculation layer | Type safety at model level without frontend blast radius |
| Rate/percentage fields | Stay as `float` | Not money amounts; no precision benefit from Money |
| Rounding (intermediate) | `RoundingMode::HALF_UP` | Standard for intermediate multiply/divide steps |
| Rounding (statute) | `RoundingMode::UP` to nearest COP 1,000 | Replaces `currency_round()`; statute-driven, not global |
| Frontend serialization | `toArray()` override on models | Converts `Money` → float for Inertia; controllers unchanged |

---

## Rename: CurrencyUnit → FiscalUnit

Rename the entire `CurrencyUnit` domain to `FiscalUnit` as part of this refactor:

- Models: `CurrencyUnit` → `FiscalUnit`, `CurrencyUnitValue` → `FiscalUnitValue`, `CurrencyUnitRange` → `FiscalUnitRange`
- Tables: `currency_units` → `fiscal_units`, `currency_unit_values` → `fiscal_unit_values`, `currency_unit_ranges` → `fiscal_unit_ranges`
- All references in controllers, services, `CalculationContext`, factories, tests, routes, and Wayfinder types

Delivered as a new migration using `Schema::rename()` + model/class renames.

---

## Architecture

```
DB decimal(29,2)
    ↕ MoneyCast (×100 / ÷100 via bcmath)
Eloquent Model  (monetary attrs → Money)
    ↓
Calculators     (Money arithmetic: add, multiply, divide)
    ↓
Result DTOs     (Money fields)
    ↓
Model toArray() (Money → float for Inertia)
    ↓
Vue             (unchanged — receives same number type)
```

No new top-level directories. No DB schema changes beyond the FiscalUnit rename migration.

---

## New: `MoneyCast`

**File:** `app/Casts/MoneyCast.php`

```php
public function get($model, string $key, mixed $value, array $attributes): Money
{
    return new Money((int) bcmul((string) $value, '100', 0), new Currency('COP'));
}

public function set($model, string $key, mixed $value, array $attributes): string
{
    return bcdiv((string) $value->getAmount(), '100', 2);
}
```

`bcmul`/`bcdiv` throughout — no float arithmetic in the cast itself.

---

## New: `money_to_float()` Helper

Replaces `currency_round()` in `app/Helpers.php`:

```php
function money_to_float(Money $money): float
{
    return (float) bcdiv((string) $money->getAmount(), '100', 2);
}
```

`currency_round()` is **deleted**. Rounding to COP 1,000 moves into the calculator (see below).

---

## Model Changes

Add `MoneyCast` to monetary fields only. Rates/percentages (`decimal(8,2)`) stay as float.

| Model | Fields |
|---|---|
| `PropertyRecord` | `appraisal_value` |
| `Assessment` | `total_value`, `total_interest`, `total_incentive_discount`, `total_interest_discount`, `total` |
| `AssessmentDetail` | `value`, `interest`, `incentive_discount`, `interest_discount`, `total` |
| `Invoice` | `administrative_charge` |
| `AccountStatement` | `administrative_charge` |
| `FiscalUnitValue` | `value` |
| `FiscalUnitRange` | `start`, `end` |
| `ElectronicPayment` | `amount` |

Each of the above models also overrides `toArray()` to call `money_to_float()` on Money fields so Inertia serialization produces the same `number` type the frontend expects today.

`FiscalUnit::exchangeFrom(float $value): float` → `exchangeFrom(Money $value): Money`.

---

## Calculator Layer Changes

Result DTOs (`AssessmentCalculationResult`, `DetailCalculationResult`) replace `float` fields with `Money`. `toModel()` is unchanged — `MoneyCast::set()` handles the DB conversion on save.

Key arithmetic translations:

| Float (today) | MoneyPHP |
|---|---|
| `$rate * $appraisal / $divisor` | `$appraisal->multiply($rate)->divide($divisor, RoundingMode::HALF_UP)` |
| `$discount / 100 * $value` | `$value->multiply(bcdiv($discount, '100', 10), RoundingMode::HALF_UP)` |
| `$value * $dailyRate * $days / 100` | `$value->multiply($dailyRate)->multiply($days)->divide('100', RoundingMode::HALF_UP)` |
| `$a + $b` | `$a->add($b)` |
| `$a - $b` | `$a->subtract($b)` |

### Statute-driven rounding (replaces `currency_round`)

Inside `FiscalYearAssessmentCalculator`, after totals are accumulated:

```php
if ($context->statute->round_to_thousands) {
    $unit = new Money(100_000, new Currency('COP')); // 1,000 COP in centavos
    $remainder = $total->mod($unit);
    if (!$remainder->isZero()) {
        $total = $total->add($unit->subtract($remainder));
    }
}
```

No global rounding helper. `LateInterestCalculator` uses `Money` arithmetic directly.

---

## Testing

No new test files. Updates to existing tests:

| Test | Change |
|---|---|
| `TreasuryCalculationTest` | Assert `Money` on result DTOs using `$expected->equals($actual)` |
| `PropertyTaxDocumentGenerationTest` | Verify `MoneyCast` DB round-trip |
| `ElectronicPaymentTest` | Update `amount` factory value and assertions to `Money` |
| `MoneyCastTest` (new unit test) | Zero, large values, DB round-trip, centavo boundary |

Factories that set monetary fields with floats use the float value and let `MoneyCast::set()` handle conversion, or use `new Money(int, new Currency('COP'))` directly — follow existing factory conventions.

---

## Docs Update

Update `docs/treasury-property-tax.md` and `docs/backend-guide.md` to document:

- `MoneyCast` and how to apply it to new monetary fields
- `money_to_float()` for Inertia serialization
- `FiscalUnit` rename (remove all `CurrencyUnit` references)
- Deleted `currency_round()` and where rounding now lives

---

## Verification

1. `php artisan test --compact tests/Unit/Casts/MoneyCastTest.php`
2. `php artisan test --compact tests/Feature/Treasury/TreasuryCalculationTest.php`
3. `php artisan test --compact tests/Feature/Treasury/ElectronicPaymentTest.php`
4. `php artisan test --compact` (full suite — 100/100 baseline)
5. Spot-check an assessment calculation result: DB decimal → model `Money` → `toArray()` float matches original value
