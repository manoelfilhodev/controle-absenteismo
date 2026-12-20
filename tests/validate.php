<?php

declare(strict_types=1);

use App\Http\Controllers\AttendanceController;
use App\Models\Account;
use App\Support\ClientContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function verify(bool $condition, string $case): void
{
    if (!$condition) {
        throw new RuntimeException($case);
    }
    echo "[OK] $case\n";
}

function rejectsCall(callable $action, string $message): bool
{
    try {
        $action();
    } catch (DomainException $error) {
        return str_contains($error->getMessage(), $message);
    }

    return false;
}

if (!$app->environment('testing')) {
    fwrite(STDERR, "Execute com APP_ENV=testing.\n");
    exit(1);
}

if (in_array('--mysql', $argv, true)) {
    $connection = DB::connection();
    $database = $connection->getDatabaseName();
    verify(
        $connection->getDriverName() === 'mysql'
        && is_string($database)
        && preg_match('/^(?:[a-z0-9]+_)?controle_absenteismo_test$/D', $database) === 1,
        'MySQL aponta para o banco exclusivo de teste'
    );
    $actualDatabase = $connection->selectOne('SELECT DATABASE() AS database_name', [], false);
    verify($actualDatabase->database_name === $database, 'Servidor confirmou o banco exclusivo de teste');
    verify(Schema::getTables($database) === [], 'Banco de teste está vazio');
} else {
    config(['database.connections.validation' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]]);
    DB::setDefaultConnection('validation');
}

verify(Artisan::call('migrate', ['--force' => true]) === 0, 'Migrations centrais aplicadas');
$legacyRoster = tempnam(sys_get_temp_dir(),'abs-roster-');
try {
    file_put_contents($legacyRoster, '| CHAPA | NOME | TURNO | LOCAL | LÍDER RESPONSÁVEL |'."\n"
        .'| 92999 | PESSOA QA | A | DOCA | EQUIPE QA |');
    verify(count(readRoster($legacyRoster)) === 1, 'Headcount Markdown aceita o cabeçalho acentuado');
} finally {
    unlink($legacyRoster);
}

$team = 'responsavel:91001';
$otherTeam = 'responsavel:91002';
$day = '2026-12-18';
$hr = Account::create([
    'badge' => '91001', 'name' => 'RH TESTE', 'role' => 'hr', 'team' => $team,
    'secret_hash' => Hash::make('Somente-para-teste-123'), 'active' => true,
    'must_change_password' => false,
]);
$leader = new Account(['active' => true, 'role' => 'leader']);
$supervisor = new Account(['active' => true, 'role' => 'supervisor']);
$admin = new Account(['active' => true, 'role' => 'admin']);
verify(Gate::forUser($hr)->allows('correct-attendance'), 'RH pode corrigir status');
verify(Gate::forUser($supervisor)->allows('correct-attendance'), 'Supervisão pode corrigir status');
verify(Gate::forUser($leader)->denies('view-attendance'), 'Liderança não tem acesso ao relatório gerencial');
verify(Gate::forUser($admin)->allows('manage-headcount'), 'Administração gerencia headcount');
$pending = new Account(['active' => true, 'role' => 'hr', 'must_change_password' => true]);
verify(Gate::forUser($pending)->denies('correct-attendance'), 'Troca inicial de senha bloqueia permissões');
verify(
    in_array('can:view-attendance', app('router')->getRoutes()->getByName('attendance.export')->gatherMiddleware(), true),
    'Exportação protegida pelo gate do relatório'
);

$provider = DB::table('providers')->insertGetId(['name' => 'PRESTADORA TESTE']);
$person = function (string $badge, string $name, string $personTeam, ?int $providerId = null): int {
    return DB::table('people')->insertGetId([
        'source_key' => 'teste:'.$badge, 'person_badge' => $badge, 'name' => $name,
        'team' => $personTeam, 'shift' => '1', 'area' => 'DOCA', 'provider_id' => $providerId,
    ]);
};
$automatic = $person('92001', 'PRESENCA TESTE', $team);
$absence = $person('92002', '=1+1', $team, $provider);
$vacation = $person('92003', 'FERIAS TESTE', $team);
$outsider = $person('92004', 'OUTRA EQUIPE', $otherTeam);
DB::table('planned_leaves')->insert([
    'person_id' => $vacation, 'status' => 'FERIAS', 'starts_on' => $day,
    'returns_on' => '2026-12-19', 'created_by' => $hr->id, 'created_at' => $day.' 12:00:00',
]);

$db = DB::connection()->getPdo();
$user = $hr->toArray();
$version = rosterVersion(shiftRoster($db, $user, '1', $day));
verify(rejectsCall(fn()=>saveCall($db,$user,$day,'1',$version,[$outsider=>'FALTA']), 'Ocorrência inválida'),
    'Colaborador de outra equipe fica fora do fechamento');
verify(rejectsCall(fn()=>saveCall($db,$user,$day,'1',$version,[$vacation=>'FALTA']), 'Ocorrência inválida'),
    'Férias planejadas têm prioridade');
verify(rejectsCall(fn()=>saveCall($db,$user,$day,'1',str_repeat('0',64),[]), 'lista da equipe mudou'),
    'Alterações de lista invalidam formulário antigo');
$closure = saveCall($db,$user,$day,'1',$version,[$absence=>'FALTA']);
$statuses = DB::table('attendance')->where('closure_id',$closure)->pluck('status','person_id');
verify($statuses->count() === 3 && $statuses[$automatic] === 'PRESENTE' && $statuses[$absence] === 'FALTA'
    && $statuses[$vacation] === 'FERIAS', 'RH vinculado fecha chamada com presença implícita e férias');
verify(rejectsCall(fn()=>saveCall($db,$user,$day,'1',$version,[]), 'já fechou'),
    'Fechamento duplicado é recusado');
$totals = attendanceTotals($statuses->countBy()->all());
verify(
    $totals['absent'] === 1 && $totals['base'] === 2 && (float)$totals['rate'] === 50.0,
    'Taxa usa falta e presença da chamada e exclui férias'
);

$request = Request::create('/relatorios/chamada/excel?from='.$day.'&to='.$day.'&status=FALTA');
$controller = app(AttendanceController::class);
$output = $controller->exportAttendance($request,'excel');
verify(str_contains((string)$output->headers->get('Content-Type'),'spreadsheetml'), 'Excel fornece o tipo XLSX');
$temp = tempnam(sys_get_temp_dir(),'abs-qa-');
try {
    ob_start();
    try {
        $output->sendContent();
        $bytes = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    file_put_contents($temp,$bytes);
    $book = IOFactory::createReader('Xlsx')->load($temp);
    $details = $book->getSheetByName('Registros');
    verify($details->getHighestDataRow() === 2 && $details->getCell('G2')->getValue() === 'Falta',
        'Exportação Excel respeita o status selecionado');
    verify($details->getCell('B2')->getValue() === '=1+1' && $details->getCell('B2')->getDataType() === 's',
        'Dados de colaboradores são gravados como texto no Excel');
} finally {
    unlink($temp);
}
$print = $controller->exportAttendance($request,'pdf')->getContent();
verify(str_contains($print,'Imprimir / salvar PDF') && str_contains($print,'=1+1')
    && !str_contains($print,'PRESENCA TESTE'), 'Versão para PDF contém os registros filtrados');

$otherLeader = Account::create([
    'badge' => '91002', 'name' => 'RESPONSAVEL QA BETA', 'role' => 'leader', 'team' => $otherTeam,
    'secret_hash' => Hash::make('Somente-para-teste-456'), 'active' => true,
    'must_change_password' => false,
]);
DB::table('people')->where('id',$automatic)->update(['team'=>$otherTeam]);
$destination = $otherLeader->toArray();
$sameDay = shiftRoster($db,$destination,'1',$day);
$nextDay = shiftRoster($db,$destination,'1','2026-12-19');
verify(array_map('intval',array_column($sameDay,'id')) === [$outsider],
    'Transferência após o fechamento preserva a primeira apuração do dia');
verify(in_array($automatic,array_map('intval',array_column($nextDay,'id')),true),
    'Pessoa transferida aparece na equipe de destino no dia seguinte');
$destinationClosure = saveCall($db,$destination,$day,'1',rosterVersion($sameDay),[]);
verify(DB::table('attendance')->where('person_id',$automatic)->count() === 1
    && DB::table('attendance')->where('closure_id',$destinationClosure)->count() === 1,
    'Dois fechamentos no mesmo dia não duplicam a pessoa transferida');

$context = app(ClientContext::class);
$original = $context->current();
$id = $context->central()->table('client_registry')->insertGetId([
    'name' => 'CLIENTE QA', 'slug' => 'cliente-qa', 'is_primary' => false, 'ready' => true,
]);
$tenant = $context->central()->table('client_registry')->where('id',$id)->first();

// SQLite em memória usa uma conexão por base. MySQL verifica prefixos na mesma base física.
$context->activate($tenant);
verify($context->migrateCurrent() === 0, 'Migrations do cliente adicional aplicadas');
verify(DB::table('attendance')->count() === 0 && DB::table('accounts')->count() === 0,
    'Cliente adicional não enxerga chamada ou conta do cliente original');
DB::table('settings')->insert(['name'=>'calendar:'.$day,'value'=>'{"type":"holiday","note":"QA"}']);
$context->activate($original);
verify(DB::table('attendance')->count() === 4 && !DB::table('settings')->where('name','calendar:'.$day)->exists(),
    'Chamada e calendário permanecem isolados por cliente');
echo "Validação concluída.\n";
