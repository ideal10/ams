<script setup lang="ts">
/**
 * The white sheet of the printed national ICA form (form 300) and its look.
 * The CS3 colours live here as `--ica-*` variables on `.ica-sheet`, so they
 * reach nothing outside it; the section, row and field classes below are
 * used by the other `ica-sheet` components. The grid follows the original
 * (vertical section titles, row numbers, 12-column cells) on screens from
 * 800px up; below that, rows stack and nothing scrolls sideways.
 */
</script>

<template>
    <div class="ica-sheet">
        <slot />
    </div>
</template>

<style>
.ica-sheet {
    /* Page-scoped tokens, measured on the CS3 form (blue theme). */
    --ica-theme: #7ba5f1;
    --ica-theme-fill: #7ba5f159;
    --ica-field: #fffede;
    --ica-field-focus: #fffca8;
    --ica-field-focus-shadow: 0 0 4px #acacac;
    --ica-disabled: #f6f6f6;
    --ica-error-bg: #ffe9e9;
    --ica-error-border: #fe9e9e;
    --ica-balloon-bg: #ff8080;
    --ica-balloon-border: #ff5a5a;
    --ica-label: #3c3c3c;
    --ica-badge: #7ba5f1;

    box-sizing: border-box;
    width: 100%;
    padding: clamp(0.75rem, 3vw, 2.8rem);
    background: #fff;
    box-shadow: 0 0 3px #747474;
    color: #000;
    font-family: "Arial Narrow", Roboto, -apple-system, BlinkMacSystemFont, "Segoe UI", "Helvetica Neue", Arial, "Noto Sans", sans-serif;
    font-size: 10pt;
    line-height: 1.25;
}

.ica-sheet *,
.ica-sheet *::before,
.ica-sheet *::after {
    box-sizing: border-box;
}

/* Header ------------------------------------------------------------------ */

.ica-head {
    display: grid;
    grid-template-columns: 1fr auto;
    align-items: start;
    gap: 0.5rem 1rem;
    margin-bottom: 0.9rem;
    text-align: center;
}

.ica-head__entity {
    margin: 0;
    font-size: 20pt;
    font-weight: 600;
    line-height: 1.2;
    text-transform: uppercase;
}

.ica-head__title {
    margin: 0.25rem auto 0;
    max-width: 38rem;
    font-size: 13pt;
    font-weight: 600;
    text-transform: uppercase;
}

.ica-head__nit {
    margin: 0.35rem 0 0;
    font-size: 10pt;
    font-weight: 600;
}

.ica-head__badge {
    min-width: 8rem;
    padding: 0.15rem 1rem;
    background: var(--ica-badge);
    color: #fff;
    font-size: 16pt;
    font-weight: 900;
    text-align: center;
}

/* Boxes and rows ---------------------------------------------------------- */

.ica-box,
.ica-section {
    border: 1px solid var(--ica-theme);
}

.ica-section {
    display: grid;
    grid-template-columns: 5% minmax(0, 1fr);
    margin-top: -1px;
}

.ica-box {
    margin-top: -1px;
}

.ica-box:first-of-type {
    margin-top: 0;
}

.ica-section__title {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 0.4rem 0;
    border-right: 1px solid var(--ica-theme);
    background: var(--ica-theme-fill);
    font-size: 10pt;
    font-weight: 600;
    text-align: center;
    text-transform: uppercase;
}

.ica-section__title span {
    max-inline-size: 15rem;
    writing-mode: vertical-rl;
    transform: rotate(180deg);
}

.ica-section__rows {
    min-width: 0;
}

.ica-row {
    display: grid;
    grid-template-columns: 3.7% minmax(0, 1fr);
    border-bottom: 1px solid var(--ica-theme);
}

.ica-row:last-child {
    border-bottom: 0;
}

.ica-row__no {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 0 0.2rem;
    border-right: 1px solid var(--ica-theme);
    font-size: 11pt;
}

.ica-row__body {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 23%;
    min-width: 0;
}

.ica-row__body--wide {
    grid-template-columns: minmax(0, 1fr);
}

.ica-row__label {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0 0.3em;
    padding: 5px;
    border-right: 1px solid var(--ica-theme);
    text-transform: uppercase;
}

.ica-row__body--wide > .ica-row__label {
    border-right: 0;
}

.ica-row__hint {
    font-weight: 400;
    text-transform: none;
}

.ica-row--deduction .ica-row__label {
    padding-left: 10px;
}

.ica-row--total .ica-row__label,
.ica-row--strong .ica-row__label {
    font-weight: 600;
}

.ica-row--total .ica-row__label {
    background: var(--ica-theme-fill);
}

.ica-row--discount .ica-row__label {
    color: #f00;
    font-weight: 600;
}

.ica-row--discount .ica-field--readonly {
    color: #f00;
}

.ica-row__value {
    min-width: 0;
    padding: 1px;
}

.ica-row__error {
    padding: 2px 5px;
    background: var(--ica-balloon-bg);
    border: 1px solid var(--ica-balloon-border);
    color: #fff;
    font-size: 8pt;
    font-weight: 600;
}

/* Labelled cells (section A, the header) ----------------------------------- */

.ica-cells {
    display: grid;
    grid-template-columns: repeat(12, minmax(0, 1fr));
    gap: 1px;
    min-width: 0;
    background: var(--ica-theme);
}

.ica-cells + .ica-cells {
    border-top: 1px solid var(--ica-theme);
}

.ica-cell {
    grid-column: span var(--span, 12);
    min-width: 0;
    padding: 1px;
    background: #fff;
}

.ica-cell__label {
    display: block;
    padding-left: 1px;
    color: var(--ica-label);
    font-size: 8pt;
    font-weight: 600;
    text-transform: uppercase;
}

.ica-cell--bare {
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
}

.ica-check {
    display: inline-block;
    width: 16px;
    height: 16px;
    margin-left: 0.5rem;
    vertical-align: middle;
    border: 1px solid #999;
    border-radius: 50%;
    background: #fff;
}

.ica-check--on {
    background: radial-gradient(circle, #194588 0 38%, #fff 42%);
    border-color: #194588;
}

/* Fields -------------------------------------------------------------------- */

.ica-field {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    width: 100%;
    min-height: 25px;
    margin: 0;
    padding: 0 5px;
    border: 0;
    border-radius: 0;
    background: var(--ica-field);
    color: #000;
    font: inherit;
    font-size: 11pt;
    font-weight: 600;
    text-align: right;
    appearance: none;
    -moz-appearance: textfield;
}

.ica-field::-webkit-outer-spin-button,
.ica-field::-webkit-inner-spin-button {
    margin: 0;
    -webkit-appearance: none;
}

.ica-field--left {
    justify-content: flex-start;
    text-align: left;
}

.ica-field--center {
    justify-content: center;
    text-align: center;
}

.ica-field:focus,
.ica-field:focus-visible {
    outline: none;
    background: var(--ica-field-focus);
    box-shadow: var(--ica-field-focus-shadow);
}

.ica-field::placeholder {
    color: #555;
    font-weight: 600;
}

.ica-field--readonly {
    background: var(--ica-disabled);
}

.ica-field--invalid {
    background: var(--ica-error-bg);
    box-shadow: inset 0 0 0 1px var(--ica-error-border);
}

select.ica-field {
    text-align-last: center;
}

/* Section C: the activity table -------------------------------------------- */

.ica-activity {
    display: grid;
    grid-template-columns: 17% 21% 20% 15% minmax(0, 1fr);
    border-bottom: 1px solid var(--ica-theme);
}

.ica-activity:last-child {
    border-bottom: 0;
}

.ica-activity > * {
    min-width: 0;
    padding: 1px;
    border-left: 1px solid var(--ica-theme);
}

.ica-activity > :first-child {
    display: flex;
    align-items: center;
    padding: 5px;
    border-left: 0;
    text-transform: uppercase;
}

.ica-activity--head > * {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 5px;
    font-weight: 600;
    text-align: center;
    text-transform: uppercase;
}

.ica-activity--head > :first-child {
    justify-content: flex-start;
}

.ica-activity__cell-label {
    display: none;
}

.ica-activity--total .ica-activity__sum {
    display: flex;
    align-items: center;
    font-weight: 600;
}

.ica-more {
    width: 100%;
    min-height: 25px;
    border: 0;
    background: var(--ica-theme);
    color: #fff;
    font: inherit;
    font-size: 11pt;
    font-weight: 600;
    text-transform: uppercase;
    cursor: pointer;
}

.ica-more:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.ica-remove {
    flex: none;
    width: 25px;
    height: 25px;
    border: 0;
    background: transparent;
    color: #9a1f1f;
    cursor: pointer;
}

/* Activity picker ----------------------------------------------------------- */

.ica-picker {
    position: relative;
}

.ica-picker__field {
    justify-content: space-between;
    gap: 0.25rem;
    text-align: left;
    cursor: pointer;
}

.ica-picker__text {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.ica-picker__text--placeholder {
    color: #757575;
}

.ica-picker__icon {
    flex: none;
    color: #194588;
}

.ica-picker__panel {
    position: absolute;
    z-index: 30;
    top: 100%;
    left: 0;
    width: min(32rem, 90vw);
    border: 1px solid var(--ica-theme);
    background: #fff;
    box-shadow: 0 4px 12px #0003;
    text-transform: none;
}

.ica-picker__search {
    margin: 4px;
    width: calc(100% - 8px);
    text-align: left;
    justify-content: flex-start;
}

.ica-picker__list {
    max-height: 14rem;
    margin: 0;
    padding: 0;
    overflow-y: auto;
    list-style: none;
}

.ica-picker__option {
    display: block;
    width: 100%;
    padding: 4px 8px;
    border: 0;
    background: transparent;
    font: inherit;
    font-weight: 400;
    text-align: left;
    cursor: pointer;
}

.ica-picker__option[aria-selected="true"],
.ica-picker__option:hover {
    background: var(--ica-theme-fill);
}

.ica-picker__empty {
    padding: 6px 8px;
    color: var(--ica-label);
}

/* Phones: rows stack, nothing scrolls sideways --------------------------------- */

@media (max-width: 799px) {
    .ica-sheet {
        font-size: 11pt;
    }

    .ica-head {
        grid-template-columns: 1fr;
    }

    .ica-head__entity {
        font-size: 15pt;
    }

    .ica-head__title {
        font-size: 11pt;
    }

    .ica-head__badge {
        justify-self: center;
    }

    .ica-section {
        grid-template-columns: minmax(0, 1fr);
    }

    .ica-section__title {
        justify-content: flex-start;
        padding: 0.45rem 0.6rem;
        border-right: 0;
        border-bottom: 1px solid var(--ica-theme);
    }

    .ica-section__title span {
        max-inline-size: none;
        writing-mode: horizontal-tb;
        transform: none;
    }

    .ica-row {
        grid-template-columns: 2.25rem minmax(0, 1fr);
    }

    .ica-row__body {
        grid-template-columns: minmax(0, 1fr);
    }

    .ica-row__label {
        border-right: 0;
    }

    .ica-row__value {
        padding: 2px 6px 8px;
    }

    .ica-cells {
        grid-template-columns: minmax(0, 1fr);
    }

    .ica-cell {
        grid-column: auto;
    }

    .ica-activity {
        grid-template-columns: minmax(0, 1fr);
        padding: 4px 0 8px;
    }

    .ica-activity > * {
        padding: 2px 8px;
        border-left: 0;
    }

    .ica-activity > :first-child {
        padding: 5px 8px;
        font-weight: 600;
    }

    .ica-activity--head {
        display: none;
    }

    .ica-activity__cell-label {
        display: block;
        color: var(--ica-label);
        font-size: 8pt;
        font-weight: 600;
        text-transform: uppercase;
    }

    .ica-picker__panel {
        width: 100%;
    }
}
</style>
