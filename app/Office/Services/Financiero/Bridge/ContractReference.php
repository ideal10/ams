<?php

namespace App\Office\Services\Financiero\Bridge;

use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * The reference of the contract in the guides, written from the message
 * classes, `BridgeCode` and the example files, so it cannot fall behind them.
 * `financiero:refresh-contract` puts it in the guides.
 */
class ContractReference
{
    public const string START = '<!-- contract:start -->';

    public const string END = '<!-- contract:end -->';

    /** @var array<string, string> The guides that hold it, by language. */
    public const array GUIDES = ['en' => 'docs/financiero-bridge.md', 'es' => 'docs/es/puente-financiero.md'];

    private const array TEXTS = [
        'en' => [
            'generated' => 'Written by `financiero:refresh-contract`: change the message classes or the example files, not this part.',
            'messages' => 'What AMS sends',
            'messages_head' => '| Message | Endpoint | Done when | Needs | Dry run |',
            'always' => '—',
            'later_cycles' => '`%s` from the second cycle on',
            'yes' => 'yes',
            'no' => 'no',
            'fields' => 'Their fields, in order (`?` may be empty):',
            'others' => 'What AMS reads, and what Financiero sends or reads',
            'others_head' => '| Example file | Who calls | Call |',
            'ams_to_financiero' => 'AMS',
            'financiero_to_ams' => 'Financiero',
            'codes' => 'Codes, and what staff are told to do',
            'codes_head' => '| Code | Advice |',
        ],
        'es' => [
            'generated' => 'La escribe `financiero:refresh-contract`: cambie las clases de los mensajes o los archivos de ejemplo, no esta parte.',
            'messages' => 'Lo que envía AMS',
            'messages_head' => '| Mensaje | Endpoint | Terminado cuando | Necesita | Simulación |',
            'always' => '—',
            'later_cycles' => '`%s` desde el segundo ciclo',
            'yes' => 'sí',
            'no' => 'no',
            'fields' => 'Sus campos, en orden (`?` puede ir vacío):',
            'others' => 'Lo que consulta AMS, y lo que envía o consulta Financiero',
            'others_head' => '| Archivo de ejemplo | Quién llama | Llamada |',
            'ams_to_financiero' => 'AMS',
            'financiero_to_ams' => 'Financiero',
            'codes' => 'Códigos, y qué se le dice al funcionario',
            'codes_head' => '| Código | Qué hacer |',
        ],
    ];

    /**
     * @param  key-of<self::GUIDES>  $language
     * @param  list<array<string, mixed>>  $examples  the example files
     */
    public static function render(string $language, array $examples): string
    {
        $texts = self::TEXTS[$language];

        return implode("\n", [
            self::START,
            $texts['generated'],
            '',
            "#### {$texts['messages']}",
            '',
            $texts['messages_head'],
            '| --- | --- | --- | --- | --- |',
            ...array_map(fn (string $message): string => self::message($message, $texts), Contract::MESSAGES),
            '',
            $texts['fields'],
            '',
            ...array_map(self::fields(...), Contract::MESSAGES),
            '',
            "#### {$texts['others']}",
            '',
            $texts['others_head'],
            '| --- | --- | --- |',
            ...collect($examples)
                ->reject(fn (array $example): bool => Contract::message($example['message']) !== null)
                ->map(fn (array $example): string => "| `{$example['message']}` | {$texts[$example['direction']]} | `{$example['method']} {$example['path']}` |"),
            '',
            "#### {$texts['codes']}",
            '',
            $texts['codes_head'],
            '| --- | --- |',
            ...array_map(fn (BridgeCode $code): string => "| `{$code->value}` | {$code->advice()} |", BridgeCode::cases()),
            self::END,
        ]);
    }

    /**
     * Puts the reference in a guide, in place of the one it has.
     */
    public static function replaceIn(string $guide, string $reference): string
    {
        return Str::before($guide, self::START).$reference.Str::after($guide, self::END);
    }

    /**
     * @param  class-string<BridgeMessage>  $message
     * @param  array<string, string>  $texts
     */
    private static function message(string $message, array $texts): string
    {
        $needs = match (true) {
            $message::capability(0) !== null => "`{$message::capability(0)}`",
            $message::capability(1) !== null => sprintf($texts['later_cycles'], $message::capability(1)),
            default => $texts['always'],
        };
        $outcomes = implode(', ', array_map(fn (string $outcome): string => "`{$outcome}`", $message::OUTCOMES));

        return '| `'.$message::TYPE.'` | `'.$message::ENDPOINT."` | {$outcomes} | {$needs} | ".($message::CAN_BE_SIMULATED ? $texts['yes'] : $texts['no']).' |';
    }

    /**
     * @param  class-string<BridgeMessage>  $message
     */
    private static function fields(string $message): string
    {
        $fields = array_map(function (ReflectionParameter $field): string {
            $type = $field->getType();

            return '`'.Str::snake($field->getName()).'` '.($type instanceof ReflectionNamedType ? ($type->allowsNull() ? '?' : '').$type->getName() : 'mixed');
        }, (new ReflectionClass($message))->getConstructor()?->getParameters() ?? []);

        return '- `'.$message::TYPE.'`: '.implode(', ', $fields).'.';
    }
}
