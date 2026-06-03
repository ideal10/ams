<?php

namespace App\Private\Models;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use stdClass;

/**
 * FinancieroUser (`usuarios` table in the legacy Financiero database).
 *
 * @property string $id_usu
 * @property string $nom_usu
 * @property string $cc_usu
 * @property string $usu_usu
 * @property string $pass_usu
 * @property int $id_rol
 * @property int $est_usu
 * @property string $foto_usu
 * @property string $correo
 */
class FinancieroUser extends Model
{
    public const TABLE = 'usuarios';

    public const ID_COLUMN = 'id_usu';

    public const NAME_COLUMN = 'nom_usu';

    public const IDENTIFICATION_COLUMN = 'cc_usu';

    public const USERNAME_COLUMN = 'usu_usu';

    public const PASSWORD_COLUMN = 'pass_usu';

    protected $connection = 'financiero';

    protected $primaryKey = self::ID_COLUMN;

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $table = self::TABLE;

    protected $guarded = [];

    protected $hidden = [
        self::PASSWORD_COLUMN,
    ];

    public static function findForCredentials(ConnectionInterface $connection, string $username, string $password): ?stdClass
    {
        return $connection->table(self::TABLE)
            ->select([self::NAME_COLUMN, self::PASSWORD_COLUMN])
            ->where(self::USERNAME_COLUMN, $username)
            ->where(self::PASSWORD_COLUMN, $password)
            ->first();
    }

    public static function findByUsername(ConnectionInterface $connection, ?string $username): ?stdClass
    {
        if ($username === null) {
            return null;
        }

        return $connection->table(self::TABLE)
            ->select([self::ID_COLUMN, self::NAME_COLUMN, self::IDENTIFICATION_COLUMN, self::USERNAME_COLUMN])
            ->where(self::USERNAME_COLUMN, $username)
            ->first();
    }
}
