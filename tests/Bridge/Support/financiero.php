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
use Tests\Unit\Modules\Tesoreria\ReciboCaja\PredialChart;

$_SERVER['HTTP_HOST'] = 'testing.localhost';

require dirname(__DIR__, 3).'/financiero/vendor/autoload.php';

final class FinancieroDesk
{
    use PredialChart;

    /** Who works at the cash desk, and whose period is open. */
    private const string USER = '1010';

    private const string CASH = '110501';

    /**
     * A throwaway database with what the cash desk and the vouchers of AMS
     * need: the tables of the cash receipts and the chart of property tax,
     * both from Financiero's own tests, and the accounts of the settlements.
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

[, $action, $arguments] = $argv;

echo json_encode((new FinancieroDesk)->{$action}(...json_decode($arguments, true, flags: JSON_THROW_ON_ERROR)), JSON_THROW_ON_ERROR), "\n";
