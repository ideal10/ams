<?php

use App\Models\FinancieroServiceToken;
use Illuminate\Database\Migrations\Migration;

/**
 * Financiero reads the help and the publications with the bridge token each
 * entity already has: the tokens minted before `content:read` existed gain
 * it, so none has to be minted again. Tokens for everything (`*`) need nothing.
 */
return new class extends Migration
{
    private const string ABILITY = 'content:read';

    private const string TOKENABLE_TYPE = 'financiero_service_principal';

    public function up(): void
    {
        $this->rewrite(fn (array $abilities): array => array_intersect(['*', self::ABILITY], $abilities) === [] ? [...$abilities, self::ABILITY] : $abilities);
    }

    public function down(): void
    {
        $this->rewrite(fn (array $abilities): array => array_values(array_diff($abilities, [self::ABILITY])));
    }

    /**
     * @param  Closure(list<string>): list<string>  $change
     */
    private function rewrite(Closure $change): void
    {
        FinancieroServiceToken::query()
            ->where('tokenable_type', self::TOKENABLE_TYPE)
            ->eachById(function (FinancieroServiceToken $token) use ($change): void {
                $token->abilities = $change($token->abilities ?? []);
                $token->save();
            });
    }
};
