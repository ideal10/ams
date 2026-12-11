<?php

/**
 * Deterministic content for the ideal-10.com baselines. Run inside a checkout of
 * ideal-10.com: `php artisan tinker --execute="require 'seed.php';"` (see prepare.sh).
 * Rows are inserted directly with fixed timestamps so no audit entries or
 * random values leak into the screenshots.
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

$now = '2036-06-15 10:00:00';
$stamp = fn (int $i): array => ['created_at' => date('Y-m-d H:i:s', strtotime($now) - 86400 * (30 - $i)), 'updated_at' => $now];

$disk = Storage::disk('public');
$logo = function (string $path, string $label, string $color) use ($disk): string {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="240" height="96" viewBox="0 0 240 96"><rect width="240" height="96" rx="12" fill="'.$color.'"/><text x="120" y="56" font-family="sans-serif" font-size="24" font-weight="700" text-anchor="middle" fill="#fff">'.$label.'</text></svg>';
    $disk->put($path, $svg);

    return $path;
};

DB::table('users')->insert([
    'name' => 'Administrador', 'username' => 'admin', 'email' => null,
    'password' => Hash::make('password'), 'locale' => 'es',
    'created_at' => $now, 'updated_at' => $now,
]);
// Second user: a content editor who still has to replace a temporary password.
DB::table('users')->insert([
    'name' => 'Editora de contenido', 'username' => 'editora', 'email' => 'editora@ejemplo.com',
    'password' => Hash::make('password'), 'locale' => 'es', 'must_change_password' => true,
    'created_at' => $now, 'updated_at' => $now,
]);

// Roles (since e5b6208): the migrations already synced the permissions and created "Super admin".
$userType = (new App\Models\User)->getMorphClass();
$superAdmin = DB::table('roles')->where('name', 'Super admin')->value('id');
$editor = DB::table('roles')->insertGetId(['name' => 'Editor de contenido', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
foreach (['services', 'clients', 'componentes'] as $section) {
    foreach (['view', 'create', 'update'] as $action) {
        DB::table('role_has_permissions')->insert([
            'role_id' => $editor,
            'permission_id' => DB::table('permissions')->where('name', "$section.$action")->value('id'),
        ]);
    }
}
DB::table('model_has_roles')->insert([
    ['role_id' => $superAdmin, 'model_type' => $userType, 'model_id' => 1],
    ['role_id' => $editor, 'model_type' => $userType, 'model_id' => 2],
]);

$services = [
    ['Contabilidad pública', 'Registro contable y presupuestal para entidades territoriales.', 'balance'],
    ['Tesorería', 'Recaudo, pagos y conciliaciones bancarias en línea.', 'wallet'],
    ['Impuesto predial', 'Liquidación, facturación y cobro del impuesto predial unificado.', 'landmark'],
    ['Gestión documental', 'Archivo digital con trazabilidad de cada documento.', 'files'],
    ['Seguridad de la información', 'Controles de acceso y respaldo de la información.', 'shield-check'],
    ['Soporte y capacitación', 'Acompañamiento permanente a los funcionarios.', 'headset'],
];
foreach ($services as $i => [$name, $description, $icon]) {
    DB::table('services')->insert(['name' => $name, 'description' => $description, 'svg' => $icon, 'order' => $i + 1] + $stamp($i));
}

$palette = ['#047857', '#0f766e', '#1d4ed8', '#7c3aed', '#be123c', '#b45309', '#334155', '#0e7490'];
foreach ($palette as $i => $color) {
    $label = 'Cliente '.($i + 1);
    DB::table('clients')->insert([
        'name' => 'Municipio de '.['Aguazul', 'Barrancas', 'Cumaral', 'Dibulla', 'Espinal', 'Fusagasugá', 'Guamal', 'Honda'][$i],
        'img' => $logo('clients/cliente-'.($i + 1).'.svg', $label, $color),
        'original_name' => 'cliente-'.($i + 1).'.svg',
        'extra' => $i >= 6 ? 1 : 0, 'order' => $i + 1,
    ] + $stamp($i));
}

foreach ([['alcaldia-de-ejemplo', 'Alcaldía de Ejemplo'], ['gobernacion-de-ejemplo', 'Gobernación de Ejemplo'], ['empresa-de-servicios', 'Empresa de Servicios Públicos']] as $i => [$slug, $name]) {
    $entityId = DB::table('entities')->insertGetId([
        'slug' => $slug, 'name' => $name, 'client_id' => null,
        'logo' => $logo('entities/'.$slug.'.svg', 'Entidad '.($i + 1), $palette[$i]),
    ] + $stamp($i));

    foreach (['Portal de pagos', 'Consulta de estados de cuenta', 'Sede electrónica'] as $j => $linkName) {
        DB::table('entity_links')->insert([
            'entity_id' => $entityId, 'name' => $linkName, 'href' => 'https://ejemplo.gov.co/'.$slug.'/'.($j + 1),
            'order' => $j + 1, 'client_id' => null, 'logo' => null,
        ] + $stamp($i));
    }
}

$body = "Módulo diseñado para **simplificar** la operación diaria de la entidad.\n\n- Registro en línea\n- Reportes y consultas\n- Trazabilidad completa\n";
$content = "## Qué incluye\n\nCada módulo se integra con el resto de la plataforma.\n\n### Beneficios\n\n1. Menos tiempo en trámites.\n2. Información en tiempo real.\n3. Soporte permanente.\n\n> Todos los módulos comparten una única base de datos.\n";
foreach ([['Impuesto predial', 'landmark', 0], ['Tesorería', 'wallet', 1], ['Contabilidad', 'balance', 0], ['Nómina', 'users', 1]] as $i => [$name, $icon, $wide]) {
    DB::table('componentes')->insert([
        'slug' => str($name)->slug()->toString(), 'name' => $name, 'body' => $body, 'icon' => $icon,
        'wide' => $wide, 'content' => $content, 'order' => $i + 1,
    ] + $stamp($i));
}

$disk->put('interest-links/guia-de-usuario.txt', "Guía de usuario\n");
$disk->put('interest-links/manual-tesoreria.txt', "Manual de tesorería\n");
foreach ([
    ['Guía de usuario', null, 'interest-links/guia-de-usuario.txt', 'guia-de-usuario.pdf'],
    ['Manual de tesorería', null, 'interest-links/manual-tesoreria.txt', 'manual-tesoreria.pdf'],
    ['Contaduría General de la Nación', 'https://www.contaduria.gov.co', null, null],
    ['Ministerio de Hacienda', 'https://www.minhacienda.gov.co', null, null],
] as $i => [$title, $url, $file, $original]) {
    DB::table('interest_links')->insert([
        'title' => $title, 'url' => $url, 'file' => $file, 'original_name' => $original,
        'order' => $i + 1, 'active' => 1,
    ] + $stamp($i));
}

foreach ([['3001234567', 'whatsapp'], ['3109876543', 'dial']] as $i => [$number, $type]) {
    DB::table('support_phones')->insert(['number' => $number, 'type' => $type, 'order' => $i + 1, 'active' => 1] + $stamp($i));
}

// Data policy (since e5b6208): version 1 in force and an open draft.
$policy = "Esta política rige desde el {{fecha_vigencia}}.\n\n## Responsable del tratamiento\n\nIDEAL 10 S.A.S. trata los datos que recibe por el formulario de contacto.\n\n## Finalidades\n\n- Responder las solicitudes de información.\n- Enviar propuestas comerciales solicitadas.\n\n## Derechos de los titulares\n\nConocer, actualizar, rectificar y suprimir sus datos.\n";
DB::table('privacy_policy_versions')->insert([
    'number' => 1, 'content' => $policy, 'published_at' => '2036-06-01 09:00:00',
    'published_by_id' => 1, 'published_by_name' => 'Administrador',
    'declaration' => App\Models\PrivacyPolicyVersion::DECLARATION, 'confirmed_email' => 'admin@ejemplo.com', 'published_ip' => '127.0.0.1',
    'created_at' => '2036-06-01 09:00:00', 'updated_at' => '2036-06-01 09:00:00',
]);
DB::table('privacy_policy_versions')->insert([
    'number' => null, 'content' => $policy."\n## Transferencias\n\nNo se transfieren datos a terceros.\n",
    'created_at' => $now, 'updated_at' => $now,
]);

// Contact messages (since e5b6208). Message 1 is already read, so opening it changes nothing between runs.
foreach ([
    ['Laura', 'Gómez', 'Alcaldía de Ejemplo', '3001112233', 'laura@ejemplo.gov.co', 'Quisiéramos una demostración del módulo de predial.', '2036-06-14 08:30:00'],
    ['Andrés', 'Ruiz', 'Gobernación de Ejemplo', '3104445566', 'andres@ejemplo.gov.co', 'Necesitamos información sobre la integración con tesorería.', null],
    ['Marta', 'Pérez', 'Empresa de Servicios Públicos', '3207778899', 'marta@ejemplo.com', null, null],
] as $i => [$first, $last, $entity, $phone, $email, $message, $readAt]) {
    DB::table('contact_messages')->insert([
        'nombre' => $first, 'apellido' => $last, 'entidad' => $entity, 'telefono' => $phone, 'email' => $email,
        'message' => $message, 'privacy_policy_version_id' => 1, 'privacy_accepted_at' => date('Y-m-d H:i:s', strtotime($now) - 3600 * (3 - $i)),
        'ip_address' => '127.0.0.1', 'user_agent' => 'Mozilla/5.0', 'read_at' => $readAt,
        'created_at' => date('Y-m-d H:i:s', strtotime($now) - 3600 * (3 - $i)), 'updated_at' => $now,
    ]);
}

$paths = ['/', '/nosotros', '/ideal-10', '/contacto', '/enlaces_de_interes', '/componentes/impuesto-predial'];
for ($day = 0; $day < 30; $day++) {
    for ($v = 0; $v < 2 + $day % 4; $v++) {
        DB::table('site_visits')->insert([
            'kind' => 'view', 'path' => $paths[($day + $v) % count($paths)],
            'referrer_host' => $v % 3 === 0 ? 'google.com' : null,
            'device' => ['desktop', 'mobile', 'tablet'][($day + $v) % 3],
            'visitor' => hash('sha256', "visitor-$day-$v"),
            'visited_on' => date('Y-m-d', strtotime($now) - 86400 * $day),
            'created_at' => $now,
        ]);
    }
}
