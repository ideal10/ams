# Database Column Type Reference

This document outlines a reference sheet for the recommended column types to use
in new database migrations. It is intended to provide a consistent approach to
defining database columns across the application.

## Numeric Types

| Column Type | Description                                                                                                         |
|-------------|---------------------------------------------------------------------------------------------------------------------|
| `int`       | A standard integer type. Use for whole numbers.                                                                     |
| `smallint`  | A smaller integer type. Use for whole numbers that are expected to be small.                                        |
| `bigint`    | (Default laravel id type: `bigint(20)`) A larger integer type. Use for whole numbers that are expected to be large. |

## Floating Point Types

| Column Type     | Description                                                                                                    |
|-----------------|----------------------------------------------------------------------------------------------------------------|
| `double`        | A double-precision floating point type. Use for approximate numeric values that don't require exact precision. |
| `numeric(8,2)`  | Used for floating percentages, range: -999999.99 to 999999.99.                                                 |
| `numeric(11,2)` | Used for small to medium sized non-currency values, range: -999999999.99 to 999999999.99.                      |
| `numeric(29,2)` | Used for large currency values, range: -999999999999999999999999999.99 to 999999999999999999999999999.99.      |

## String Types

| Column Type | Description                                                        |
|-------------|--------------------------------------------------------------------|
| `varchar`   | A variable-length string type. Use for strings of varying lengths. |
| `text`      | A long text type. Use for large blocks of text.                    |

## Date and Time Types

| Column Type | Description                               |
|-------------|-------------------------------------------|
| `date`      | A date type. Use for dates without time.  |
| `datetime`  | A date and time type. Use for timestamps. |
