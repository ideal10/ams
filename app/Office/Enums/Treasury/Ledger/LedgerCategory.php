<?php

namespace App\Office\Enums\Treasury\Ledger;

/**
 * The group a ledger line belongs to, which decides what a payment covers
 * first. Every `LedgerConcept` has one, so concepts a municipality configures
 * (told apart by their code) follow the same order as the built-in ones.
 */
enum LedgerCategory: string
{
    case SANCTION = 'sanction';
    case INTEREST = 'interest';
    case TAX = 'tax';
    case CREDIT = 'credit';

    /**
     * Where a payment goes first within one fiscal year, following Estatuto
     * Tributario art. 804: sanctions, then interest, then the tax itself.
     * Lower goes first.
     */
    public function imputationOrder(): int
    {
        return match ($this) {
            self::SANCTION => 0,
            self::INTEREST => 1,
            self::TAX => 2,
            self::CREDIT => 3,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::SANCTION => 'Sanciones',
            self::INTEREST => 'Intereses',
            self::TAX => 'Impuesto',
            self::CREDIT => 'Saldo a favor',
        };
    }
}
