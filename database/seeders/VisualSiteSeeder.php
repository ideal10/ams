<?php

namespace Database\Seeders;

use App\Site\Models\PrivacyPolicyVersion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Site content for the visual-regression suite, identical to what the
 * ideal-10.com baselines were captured with (tests/Visual/ideal10/seed.php),
 * so the Site pages served by AMS can be compared with those screenshots.
 * Rows are inserted directly with fixed timestamps so no activity-log entries
 * or random values leak into the screenshots. Called by VisualSeeder.
 */
class VisualSiteSeeder extends Seeder
{
    private const NOW = '2036-06-15 10:00:00';

    public function run(): void
    {
        $disk = Storage::disk('public');

        $logo = function (string $path, string $label, string $color) use ($disk): string {
            $disk->put($path, '<svg xmlns="http://www.w3.org/2000/svg" width="240" height="96" viewBox="0 0 240 96"><rect width="240" height="96" rx="12" fill="'.$color.'"/><text x="120" y="56" font-family="sans-serif" font-size="24" font-weight="700" text-anchor="middle" fill="#fff">'.$label.'</text></svg>');

            return $path;
        };

        $services = [
            ['Contabilidad pública', 'Registro contable y presupuestal para entidades territoriales.', 'balance'],
            ['Tesorería', 'Recaudo, pagos y conciliaciones bancarias en línea.', 'wallet'],
            ['Impuesto predial', 'Liquidación, facturación y cobro del impuesto predial unificado.', 'landmark'],
            ['Gestión documental', 'Archivo digital con trazabilidad de cada documento.', 'files'],
            ['Seguridad de la información', 'Controles de acceso y respaldo de la información.', 'shield-check'],
            ['Soporte y capacitación', 'Acompañamiento permanente a los funcionarios.', 'headset'],
        ];
        foreach ($services as $i => [$name, $description, $icon]) {
            DB::table('services')->insert(['name' => $name, 'description' => $description, 'svg' => $icon, 'order' => $i + 1] + $this->stamp($i));
        }

        $palette = ['#047857', '#0f766e', '#1d4ed8', '#7c3aed', '#be123c', '#b45309', '#334155', '#0e7490'];
        $towns = ['Aguazul', 'Barrancas', 'Cumaral', 'Dibulla', 'Espinal', 'Fusagasugá', 'Guamal', 'Honda'];
        foreach ($palette as $i => $color) {
            DB::table('clients')->insert([
                'name' => 'Municipio de '.$towns[$i],
                'img' => $logo('clients/cliente-'.($i + 1).'.svg', 'Cliente '.($i + 1), $color),
                'original_name' => 'cliente-'.($i + 1).'.svg',
                'extra' => $i >= 6 ? 1 : 0,
                'order' => $i + 1,
            ] + $this->stamp($i));
        }

        // Directory-only entities (no tenant) in the unified `entities` table,
        // with fixed (valid, so routes bind them) ULIDs that do not consume
        // VisualSeeder's ULID sequence.
        $entities = [['alcaldia-de-ejemplo', 'Alcaldía de Ejemplo'], ['gobernacion-de-ejemplo', 'Gobernación de Ejemplo'], ['empresa-de-servicios', 'Empresa de Servicios Públicos']];
        foreach ($entities as $i => [$slug, $name]) {
            $entityId = sprintf('01HSEEDENT%016d', $i + 1);
            DB::table('entities')->insert([
                'id' => $entityId,
                'slug' => $slug,
                'name' => $name,
                'is_active' => 1,
                'is_listed' => 1,
                'client_id' => null,
                'branding' => json_encode(['logo' => $logo('entities/'.$slug.'.svg', 'Entidad '.($i + 1), $palette[$i])]),
            ] + $this->stamp($i));

            foreach (['Portal de pagos', 'Consulta de estados de cuenta', 'Sede electrónica'] as $j => $linkName) {
                DB::table('entity_links')->insert([
                    'entity_id' => $entityId,
                    'kind' => 'website',
                    'name' => $linkName,
                    'href' => 'https://ejemplo.gov.co/'.$slug.'/'.($j + 1),
                    'order' => $j + 1,
                    'client_id' => null,
                ] + $this->stamp($i));
            }
        }

        $body = "Módulo diseñado para **simplificar** la operación diaria de la entidad.\n\n- Registro en línea\n- Reportes y consultas\n- Trazabilidad completa\n";
        $content = "## Qué incluye\n\nCada módulo se integra con el resto de la plataforma.\n\n### Beneficios\n\n1. Menos tiempo en trámites.\n2. Información en tiempo real.\n3. Soporte permanente.\n\n> Todos los módulos comparten una única base de datos.\n";
        foreach ([['Impuesto predial', 'landmark', 0], ['Tesorería', 'wallet', 1], ['Contabilidad', 'balance', 0], ['Nómina', 'users', 1]] as $i => [$name, $icon, $wide]) {
            DB::table('product_modules')->insert([
                'slug' => Str::slug($name),
                'name' => $name,
                'body' => $body,
                'icon' => $icon,
                'wide' => $wide,
                'content' => $content,
                'order' => $i + 1,
            ] + $this->stamp($i));
        }

        $disk->put('interest-links/guia-de-usuario.txt', "Guía de usuario\n");
        $disk->put('interest-links/manual-tesoreria.txt', "Manual de tesorería\n");
        $links = [
            ['Guía de usuario', null, 'interest-links/guia-de-usuario.txt', 'guia-de-usuario.pdf'],
            ['Manual de tesorería', null, 'interest-links/manual-tesoreria.txt', 'manual-tesoreria.pdf'],
            ['Contaduría General de la Nación', 'https://www.contaduria.gov.co', null, null],
            ['Ministerio de Hacienda', 'https://www.minhacienda.gov.co', null, null],
        ];
        foreach ($links as $i => [$title, $url, $file, $originalName]) {
            DB::table('interest_links')->insert([
                'title' => $title,
                'url' => $url,
                'file' => $file,
                'original_name' => $originalName,
                'order' => $i + 1,
                'active' => 1,
            ] + $this->stamp($i));
        }

        foreach ([['3001234567', 'whatsapp'], ['3109876543', 'dial']] as $i => [$number, $type]) {
            DB::table('support_phones')->insert(['number' => $number, 'type' => $type, 'order' => $i + 1, 'active' => 1] + $this->stamp($i));
        }

        // Financiero: what its users read through the bridge.
        foreach ([['Contabilidad', 1], ['Tesorería', 4], ['General', null]] as $i => [$name, $financieroModuleId]) {
            $moduleId = DB::table('help_modules')->insertGetId(['name' => $name, 'financiero_module_id' => $financieroModuleId, 'order' => $i + 1] + $this->stamp($i));

            foreach (['Primeros pasos', 'Preguntas frecuentes'] as $j => $title) {
                DB::table('help_articles')->insert([
                    'help_module_id' => $moduleId,
                    'title' => "{$title} de {$name}",
                    'slug' => Str::slug("{$title} de {$name}"),
                    'content' => $content,
                    'published' => $j === 0 ? 1 : 0,
                    'order' => $i * 2 + $j + 1,
                ] + $this->stamp($i));
            }
        }
        foreach ([['Cierre de vigencia', '2036-06-10', '2036-06-30', 'urgent'], ['Nueva versión', '2036-06-01', null, 'normal'], ['Capacitación', '2036-05-01', '2036-05-31', 'important']] as $i => [$title, $startsOn, $endsOn, $importance]) {
            DB::table('publications')->insert(['title' => $title, 'content' => $body, 'starts_on' => $startsOn, 'ends_on' => $endsOn, 'importance' => $importance] + $this->stamp($i));
        }

        $this->seedPrivacyPolicyAndContactMessages();

        $paths = ['/', '/nosotros', '/ideal-10', '/contacto', '/enlaces_de_interes', '/componentes/impuesto-predial'];
        for ($day = 0; $day < 30; $day++) {
            for ($visit = 0; $visit < 2 + $day % 4; $visit++) {
                DB::table('site_visits')->insert([
                    'kind' => 'view',
                    'path' => $paths[($day + $visit) % count($paths)],
                    'referrer_host' => $visit % 3 === 0 ? 'google.com' : null,
                    'device' => ['desktop', 'mobile', 'tablet'][($day + $visit) % 3],
                    'visitor' => hash('sha256', "visitor-{$day}-{$visit}"),
                    'visited_on' => date('Y-m-d', strtotime(self::NOW) - 86400 * $day),
                    'created_at' => self::NOW,
                ]);
            }
        }
    }

    /**
     * The data policy (version 1 in force, published by the seeded admin, and
     * an open draft with one more section) and three contact messages that
     * accepted it, the first one already read so opening it changes nothing
     * between runs.
     */
    private function seedPrivacyPolicyAndContactMessages(): void
    {
        $policy = "Esta política rige desde el {{fecha_vigencia}}.\n\n## Responsable del tratamiento\n\nIDEAL 10 S.A.S. trata los datos que recibe por el formulario de contacto.\n\n## Finalidades\n\n- Responder las solicitudes de información.\n- Enviar propuestas comerciales solicitadas.\n\n## Derechos de los titulares\n\nConocer, actualizar, rectificar y suprimir sus datos.\n";

        $versionId = DB::table('privacy_policy_versions')->insertGetId([
            'number' => 1,
            'content' => $policy,
            'published_at' => '2036-06-01 09:00:00',
            'published_by_id' => DB::table('admin_users')->where('username', 'admin')->value('id'),
            'published_by_name' => 'Administrador',
            'declaration' => PrivacyPolicyVersion::DECLARATION,
            'confirmed_email' => 'admin@ejemplo.com',
            'published_ip' => '127.0.0.1',
            'created_at' => '2036-06-01 09:00:00',
            'updated_at' => '2036-06-01 09:00:00',
        ]);
        DB::table('privacy_policy_versions')->insert([
            'number' => null,
            'content' => $policy."\n## Transferencias\n\nNo se transfieren datos a terceros.\n",
            'created_at' => self::NOW,
            'updated_at' => self::NOW,
        ]);

        $messages = [
            ['Laura', 'Gómez', 'Alcaldía de Ejemplo', '3001112233', 'laura@ejemplo.gov.co', 'Quisiéramos una demostración del módulo de predial.', '2036-06-14 08:30:00'],
            ['Andrés', 'Ruiz', 'Gobernación de Ejemplo', '3104445566', 'andres@ejemplo.gov.co', 'Necesitamos información sobre la integración con tesorería.', null],
            ['Marta', 'Pérez', 'Empresa de Servicios Públicos', '3207778899', 'marta@ejemplo.com', null, null],
        ];
        foreach ($messages as $i => [$firstName, $lastName, $organization, $phone, $email, $message, $readAt]) {
            $sentAt = date('Y-m-d H:i:s', strtotime(self::NOW) - 3600 * (3 - $i));

            DB::table('contact_messages')->insert([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'organization' => $organization,
                'phone' => $phone,
                'email' => $email,
                'message' => $message,
                'privacy_policy_version_id' => $versionId,
                'privacy_accepted_at' => $sentAt,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Mozilla/5.0',
                'read_at' => $readAt,
                'created_at' => $sentAt,
                'updated_at' => self::NOW,
            ]);
        }
    }

    /** @return array{created_at: string, updated_at: string} */
    private function stamp(int $index): array
    {
        return [
            'created_at' => date('Y-m-d H:i:s', strtotime(self::NOW) - 86400 * (30 - $index)),
            'updated_at' => self::NOW,
        ];
    }
}
