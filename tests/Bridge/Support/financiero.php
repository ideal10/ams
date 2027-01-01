<?php

/**
 * What the suite needs done inside Financiero, with Financiero's own code: its
 * classes are named as AMS's are, so they run in a process of their own (see
 * `FinancieroApp`). It answers one line of JSON.
 *
 * Usage: php financiero.php <action> <its arguments, as JSON>
 */

use App\Audit\AuditContext;
use Modules\Contabilidad\PeriodoCerrado;
use Modules\Tesoreria\ImpuestoPredial\ReciboPredialAnnulment;
use Modules\Tesoreria\PuenteAms\AvisoReciboCaja;
use Modules\Tesoreria\PuenteAms\SalidasRepository;
use Modules\Tesoreria\ReciboCaja\CobroRecibo;
use Modules\Tesoreria\ReciboCaja\DeudaPredial;
use Modules\Tesoreria\ReciboCaja\InvalidReciboCaja;
use Modules\Tesoreria\ReciboCaja\ReciboCaja;
use Modules\Tesoreria\ReciboCaja\ReciboCajaAnnulment;
use Modules\Tesoreria\ReciboCaja\ReciboCajaCatalog;
use Modules\Tesoreria\ReciboCaja\ReciboCajaRecorder;
use Tests\Unit\Modules\Mipg\Procesos\ProcesoTables;
use Tests\Unit\Modules\Tesoreria\ReciboCaja\PredialChart;
use Tests\Unit\Modules\Tesoreria\Tercero\TerceroDatabase;

$_SERVER['HTTP_HOST'] = 'testing.localhost';

require dirname(__DIR__, 3).'/financiero/vendor/autoload.php';

final class FinancieroDesk
{
    use PredialChart;

    /** Who works at the cash desk, and whose period is open. */
    private const string USER = '1010';

    private const string CASH = '110501';

    /** The income of industry and commerce a commercial taxpayer pays. */
    private const string COMMERCIAL_INCOME = '01';

    /**
     * A throwaway database with what the cash desk and the vouchers of AMS
     * need: the tables of the cash receipts and the chart of property tax,
     * both from Financiero's own tests, and the accounts of the settlements and
     * of industry and commerce.
     *
     * @return array{database: string}
     */
    public function create(): array
    {
        try {
            $this->build();
        } catch (Throwable $e) {
            $this->tearDown();

            throw $e;
        }

        return ['database' => (string) $this->database];
    }

    private function build(): void
    {
        $con = $this->chart();

        foreach ([
            'CREATE TABLE usuarios (cc_usu VARCHAR(20) NOT NULL, est_usu VARCHAR(1) NOT NULL)',
            'CREATE TABLE configbasica (nit VARCHAR(20), estado VARCHAR(1))',
            "INSERT INTO tesoingresos_predial (codigo, nombre) VALUES ('01', 'PREDIAL'), ('02', 'PREDIAL'), ('03', 'PREDIAL'), ('04', 'PREDIAL')",
        ] as $sql) {
            $con->query($sql);
        }

        // Its migration makes it.
        (new SalidasRepository($con))->createTable();
        $this->insert($con, 'tesoparametros', ['cuentacaja' => self::CASH, 'cuentapuente' => '290503', 'cobro_ambiental' => 'N']);
        $this->insert($con, 'teso_cajas', ['id' => 1, 'nombre' => 'Caja principal', 'cuenta' => self::CASH, 'principal' => 1, 'estado' => 'S']);
        $this->insert($con, 'centrocostos_seccionpresupuestal', ['id_sp' => '16']);
        $this->insert($con, 'terceros', ['cedulanit' => '900123', 'razonsocial' => 'PERSONA DE PRUEBA']);
        $this->insert($con, 'dominios', ['nombre_dominio' => 'CUENTA_MILES', 'valor_inicial' => '421005']);
        $this->insert($con, 'usuarios', ['cc_usu' => self::USER, 'est_usu' => '1']);
        $this->insert($con, 'dominios', ['nombre_dominio' => 'PERMISO_MODIFICA_DOC', 'valor_inicial' => self::USER, 'valor_final' => '2020-01-01']);

        foreach (['01', '02', '03', '04', '05', '06', '07', '08', '09'] as $concept) {
            $this->account($con, $concept, 'PR', "51{$concept}", true, false);
            $this->account($con, $concept, 'PR', "11{$concept}", false, true);
        }

        $this->industryAndCommerce($con);
    }

    /**
     * The concepts of industry and commerce: a receivable and an income each,
     * and one account for the withholdings and the discounts, which pair with
     * the receivable of the tax. Each income with its budget account.
     */
    private function industryAndCommerce(mysqli $con): void
    {
        foreach (['04' => '01', '05' => '02', '06' => '03', '00' => '04', 'P16' => '05', 'P17' => '06', 'P04' => '07', 'P12' => '08'] as $concept => $number) {
            $this->account($con, (string) $concept, 'C', "1305{$number}", true, false);
            $this->account($con, (string) $concept, 'C', "4105{$number}", false, true);
            $this->insert($con, 'tesoingresos_ica_det', ['codigo' => self::COMMERCIAL_INCOME, 'concepto' => (string) $concept, 'cuentapres' => "1.1.01.02.{$number}", 'fuente' => '1.2.1.0.00', 'estado' => 'S', 'vigencia' => '2020']);
        }

        foreach (['P11' => '240501', 'P13' => '240502', 'P14' => '530501', 'P15' => '530502', 'P10' => '530503'] as $concept => $account) {
            $this->account($con, $concept, 'C', $account, false, true);
        }
    }

    /**
     * What signing in reads, and who may: user 1 of Ideal 10, Ana (her
     * password hashed), Beto (still in plain text) and Caro, without a number.
     * No migration is pending, as they need a whole installation.
     *
     * @return array{}
     */
    public function staff(string $database): array
    {
        $con = $this->connect($database);
        $flags = 'r TINYINT, w TINYINT, u TINYINT, d TINYINT';

        foreach ([
            "ALTER TABLE usuarios ADD id_usu INT NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST, ADD nom_usu VARCHAR(100) NOT NULL DEFAULT '', ADD usu_usu VARCHAR(50) NOT NULL DEFAULT '', ADD pass_usu VARCHAR(200) NOT NULL DEFAULT '', ADD id_rol INT NOT NULL DEFAULT 5, ADD foto_usu VARCHAR(100) NOT NULL DEFAULT '', ADD correo VARCHAR(200) NOT NULL DEFAULT ''",
            "UPDATE usuarios SET id_usu = 50, usu_usu = 'PUENTECAJA', nom_usu = 'Caja'",
            'CREATE TABLE roles (id_rol INT PRIMARY KEY, nom_rol VARCHAR(100) NOT NULL)',
            "INSERT INTO roles VALUES (1, 'Superadministrador'), (5, 'Tesorería')",
            'ALTER TABLE configbasica ADD razonsocial VARCHAR(100), ADD depto VARCHAR(5), ADD mnpio VARCHAR(5), ADD sena_doc VARCHAR(20), ADD cajac_doc VARCHAR(20), ADD icbf_doc VARCHAR(20), ADD istec_doc VARCHAR(20), ADD esap_cod VARCHAR(20), ADD arl_doc VARCHAR(20)',
            "INSERT INTO configbasica (nit, estado, razonsocial) VALUES ('800', 'S', 'ENTIDAD DE PRUEBA')",
            'CREATE TABLE danemnpio (nom_mnpio VARCHAR(50), danemnpio VARCHAR(5), danedpto VARCHAR(5))',
            'CREATE TABLE modulos (id_modulo INT, llave VARCHAR(100), nombre VARCHAR(50), img VARCHAR(200), descripcion VARCHAR(200), libre VARCHAR(300), estado VARCHAR(1))',
            'CREATE TABLE niveles (id INT AUTO_INCREMENT PRIMARY KEY, id_nivel INT, llave VARCHAR(100), id_modulo INT, nombre VARCHAR(50), estado VARCHAR(1), orden INT, KEY (llave))',
            'CREATE TABLE opciones (id_opcion INT AUTO_INCREMENT PRIMARY KEY, llave VARCHAR(100), comando VARCHAR(100), nom_opcion VARCHAR(255), ruta_opcion VARCHAR(100), niv_opcion INT, orden INT, modulo INT, menu_principal INT, orden_sub_menu INT, estado INT, tipo INT, KEY (llave))',
            'CREATE TABLE modulo_rol (id_modulo INT, id_rol INT)',
            "CREATE TABLE rol_priv (id_rolpriv INT, id_rol INT, id_opcion INT, usuario_id INT, {$flags})",
            "CREATE TABLE modulos_niveles_permisos (id INT, rol_id INT, usuario_id INT, nivel_id INT, {$flags})",
            "CREATE TABLE modulos_secciones_permisos (id INT, rol_id INT, usuario_id INT, seccion_id INT, {$flags})",
            'CREATE TABLE redglobal (base VARCHAR(50), usuario VARCHAR(50))',
            'CREATE TABLE teso_funciones (id INT AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(100) NOT NULL)',
            'CREATE TABLE migrations (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(255) NOT NULL UNIQUE, batch INT UNSIGNED NOT NULL)',
        ] as $sql) {
            $con->query($sql);
        }

        foreach (glob(dirname(__DIR__, 3).'/financiero/Database/Migraciones/*.php') as $migration) {
            $con->execute_query('INSERT INTO migrations (migration, batch) VALUES (?, 1)', [basename($migration)]);
        }

        foreach ([
            [1, '900633164', 'PUENTEIDEAL', 'Ideal 10', hash('sha256', 'Clave soporte 1'), 1, 'soporte@entidad.test'],
            [2, '52.123.456', 'PUENTEANA', 'Ana pérez', hash('sha256', 'Clave vieja 1'), 5, 'ana@entidad.test'],
            [3, '80999888', 'PUENTEBETO', 'Beto gil', 'clave beto', 5, 'beto@entidad.test'],
            [4, '0', 'PUENTECARO', 'Caro paz', hash('sha256', 'Clave caro 1'), 5, ''],
        ] as $user) {
            $con->execute_query("INSERT INTO usuarios (id_usu, cc_usu, usu_usu, nom_usu, pass_usu, id_rol, correo, est_usu) VALUES (?, ?, ?, ?, ?, ?, ?, '1')", $user);
        }

        return [];
    }

    /**
     * Collects a document of AMS at the cash desk, as `teso-recibocaja.php` does.
     *
     * @return array{receipt: int, notice: string}|array{refused: string}
     */
    public function collect(string $database, int $consecutive, string $date): array
    {
        $con = $this->connect($database);
        $next = (int) $con->query('SELECT COALESCE(MAX(id_recibos), 0) + 1 FROM tesoreciboscaja')->fetch_row()[0];
        $recorder = new ReciboCajaRecorder($con, new ReciboCajaCatalog($con), new PeriodoCerrado($con), new DeudaPredial($con), new AvisoReciboCaja($con));

        try {
            $saved = $recorder->record(ReciboCaja::fromInput([
                'tipo' => '1', 'liquidacion' => (string) $consecutive, 'fecha' => $date, 'vigencia' => substr($date, 0, 4), 'numero' => (string) $next,
                'modo' => 'caja', 'cuenta' => '', 'cash_box' => '1', 'concepto' => '', 'nota' => '', 'acepta_aviso' => '',
            ]), self::USER, 'ANA', 'x', CobroRecibo::none(), $this->audit());
        } catch (InvalidReciboCaja $e) {
            return ['refused' => $e->getMessage()];
        }

        return ['receipt' => $saved->number, 'notice' => $saved->notice];
    }

    /**
     * @return array{notice: string}
     */
    public function annul(string $database, int $receipt): array
    {
        $con = $this->connect($database);

        return ['notice' => (new ReciboCajaAnnulment($con, new PeriodoCerrado($con), new ReciboPredialAnnulment($con), new AvisoReciboCaja($con)))->annul($receipt, self::USER, $this->audit())];
    }

    private function connect(string $database): mysqli
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $con = new mysqli(getenv('PROPERTY_TAX_TEST_DB_HOST'), getenv('PROPERTY_TAX_TEST_DB_USER'), getenv('PROPERTY_TAX_TEST_DB_PASSWORD'), $database, (int) getenv('PROPERTY_TAX_TEST_DB_PORT'));
        $con->set_charset('utf8');

        return $con;
    }

    private function audit(): AuditContext
    {
        return new AuditContext(4, 63, 7, '192.0.2.20', date('Y-m-d H:i:s'));
    }
}

final class FinancieroThirdParties
{
    use TerceroDatabase;

    /**
     * A throwaway database with the tables of the third party screens, from
     * Financiero's own tests.
     *
     * @return array{database: string}
     */
    public function createThirdParties(): array
    {
        try {
            $this->terceroDatabase();
        } catch (Throwable $e) {
            $this->tearDown();

            throw $e;
        }

        return ['database' => (string) $this->database];
    }
}

final class FinancieroProcessBooks
{
    use ProcesoTables;

    /**
     * A throwaway database with the processes, from Financiero's own tests.
     *
     * @return array{database: string}
     */
    public function createProcesses(): array
    {
        try {
            $this->processDatabase();
        } catch (Throwable $e) {
            $this->tearDown();

            throw $e;
        }

        return ['database' => (string) $this->database];
    }
}

[, $action, $arguments] = $argv;
$desk = match ($action) {
    'createThirdParties' => new FinancieroThirdParties,
    'createProcesses' => new FinancieroProcessBooks,
    default => new FinancieroDesk,
};

echo json_encode($desk->{$action}(...json_decode($arguments, true, flags: JSON_THROW_ON_ERROR)), JSON_THROW_ON_ERROR), "\n";
