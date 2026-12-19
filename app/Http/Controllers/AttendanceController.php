<?php

namespace App\Http\Controllers;

use App\Models\Account;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use PDO;
use PDOException;

class AttendanceController
{
    public function index(Request $request)
    {
        $db = DB::connection()->getPdo();
        $account = $request->user();
        $user = $account?->active ? $account->toArray() : false;
        $admin = $user && $user['role']==='admin';
        $view = $admin ? $request->query('view', $user['team'] ? 'call' : 'dashboard') : 'call';
        $flash = session('message');
        $teamLabels = $user ? teamNames($db) : [];
        $data = compact('user','admin','view','flash','teamLabels');
        if ($admin && $view==='settings') {
            $teams = sql($db,"SELECT DISTINCT team FROM people WHERE active=1 AND team<>'Sem líder cadastrado' ORDER BY team")->fetchAll(PDO::FETCH_COLUMN);
            $leaders = sql($db,"SELECT id,badge,name,team FROM accounts WHERE role='leader' AND active=1 ORDER BY name")->fetchAll();
            $recipients = json_decode(sql($db,"SELECT value FROM settings WHERE name='recipients'")->fetchColumn() ?: '[]',true);
            $section = $request->query('section', 'headcount');
            $section = in_array($section,['headcount','access','mail'],true) ? $section : 'headcount';
            $activePeople = DB::table('people')->where('active',true)->count();
            $data += compact('teams','leaders','recipients','section','activePeople');
        } elseif ($admin && $view==='dashboard') {
            $data['dashboard'] = $this->dashboard($db,$request,$teamLabels);
        } elseif ($user) {
            $today = date('Y-m-d');
            $days = [$today,date('Y-m-d',strtotime('-1 day'))];
            $day = in_array($request->query('day'),$days,true) ? $request->query('day') : $today;
            $shifts = sql($db,'SELECT DISTINCT shift FROM people WHERE team=? AND active=1 ORDER BY shift',[$user['team']])->fetchAll(PDO::FETCH_COLUMN);
            $shift = in_array($request->query('shift'),$shifts,true) ? $request->query('shift') : ($shifts[0] ?? '');
            $people = shiftRoster($db,$user,$shift);
            $closed = sql($db,'SELECT author_name,saved_at FROM closures WHERE call_day=? AND team=? AND shift=?',[$day,$user['team'],$shift])->fetch();
            $data += compact('day','days','shift','shifts','people','closed');
        }
        return response()->view('home',$data)->header('Cache-Control','no-store');
    }

    public function template()
    {
        return headcountTemplate();
    }

    public function action(Request $request): RedirectResponse
    {
        $input = $request->all();
        $action = $input['action'] ?? '';
        if ($action === 'login') {
            return $this->login($request);
        }
        $account = $request->user();
        if (!$account || !$account->active) return $this->message('Entre para continuar.');
        if ($action === 'logout') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return redirect()->route('home',status:303);
        }

        $db = DB::connection()->getPdo();
        $user = $account->toArray();
        if ($action === 'save') {
            $request->validate(['day'=>'required|string','shift'=>'required|string|max:16',
                'version'=>'required|string|size:64','status'=>'sometimes|array','status.*'=>'nullable|string']);
            $day = $request->input('day');
            $shift = $request->input('shift');
            $back = '?view=call&day='.rawurlencode($day).'&shift='.rawurlencode($shift);
            if (!$user['team'] || !in_array($day,[date('Y-m-d'),date('Y-m-d',strtotime('-1 day'))],true)) {
                return $this->message('Selecione hoje ou ontem para fechar a chamada.', '?view=call');
            }
            $exceptions = array_filter($request->input('status',[]),fn($status)=>$status!==null && $status!=='');
            try {
                $id = saveCall($db,$user,$day,$shift,$request->input('version'),$exceptions);
            } catch (DomainException $error) {
                return $this->message($error->getMessage(),$back);
            }
            sendNotice($db,$id);
            return $this->message('Chamada salva. As presenças foram confirmadas.', $back);
        }
        Gate::authorize('manage-attendance');
        return $this->manage($request,$db,$user,$action,$input);
    }

    private function login(Request $request): RedirectResponse
    {
        $values = $request->validate(['badge'=>'required|string|regex:/^[0-9]{1,20}$/D', 'password'=>'required|string|max:72']);
        $keys = ['login:ip:'.$request->ip()=>40,'login:badge:'.$values['badge']=>10];
        foreach ($keys as $key=>$limit) {
            if (RateLimiter::tooManyAttempts($key,$limit)) {
                return $this->message('Muitas tentativas. Tente novamente em alguns minutos.');
            }
            RateLimiter::hit($key,300);
        }
        if (strlen($values['password'])>72
            || !Auth::attempt(['badge'=>$values['badge'],'password'=>$values['password'],'active'=>true])) {
            return $this->message('Crachá ou senha inválidos.');
        }
        RateLimiter::clear('login:badge:'.$values['badge']);
        $request->session()->regenerate();
        return redirect()->route('home',status:303);
    }

    private function message(string $text, string $next = ''): RedirectResponse
    {
        return redirect()->to(route('home').$next,303)->with('message',$text);
    }

    private function manage(Request $request, PDO $db, array $user, string $action, array $input): RedirectResponse
    {
        $section = match ($action) {
            'bind','unbind','leader','disable' => 'access',
            'recipients' => 'mail',
            default => 'headcount',
        };
        $settingsPage = '?view=settings&section='.$section;
        try {
            if ($action === 'import') {
                $file = $request->file('roster');
                if (!$file || !$file->isValid() || $file->getSize()>5_000_000) {
                    throw new DomainException('Selecione uma planilha Excel .xlsx de até 5 MB.');
                }
                $extension = strtolower($file->getClientOriginalExtension());
                if ($extension === 'xlsx') {
                    try {
                        [$people,$teamNames] = parseHeadcount(spreadsheetRows($file->getPathname()));
                    } catch (PhpOffice\PhpSpreadsheet\Reader\Exception $error) {
                        throw new DomainException('Não foi possível abrir o Excel. Confira o formato .xlsx.');
                    }
                } elseif ($extension === 'md') {
                    $people = readRoster($file->getPathname());
                    $teamNames = [];
                } else {
                    throw new DomainException('Envie um arquivo .xlsx.');
                }
                DB::transaction(function () use ($people,$teamNames,$db): void {
                    DB::table('people')->update(['active'=>false]);
                    $fields = ['source_key','name','team','shift','area'];
                    $metadata = array_intersect_key(reset($people), array_flip(['admitted_on','job_title']));
                    $records = array_map(
                        fn($person)=>array_combine($fields,array_slice($person,0,5)) + ['active'=>true]
                            + array_intersect_key($person,$metadata),
                        array_values($people)
                    );
                    foreach (array_chunk($records,250) as $chunk) {
                        DB::table('people')->upsert($chunk,['source_key'],['name','team','shift','area','active',...array_keys($metadata)]);
                    }
                    if ($teamNames) {
                        $allNames = $teamNames + teamNames($db);
                        DB::table('settings')->upsert(
                            ['name'=>'team_names','value'=>json_encode($allNames,JSON_THROW_ON_ERROR)],['name'],['value']
                        );
                        foreach (array_keys($teamNames) as $teamId) {
                            if (!Account::where('team',$teamId)->where('active',true)->exists()) {
                                Account::where('badge',substr($teamId,strlen('responsavel:')))
                                    ->where('active',true)->where('role','leader')->update(['team'=>$teamId]);
                            }
                        }
                    }
                }, 3);
                return $this->message(count($people).' colaboradores ativos importados.', $settingsPage);
            }
            if ($action === 'unbind') {
                sql($db,'UPDATE accounts SET team=NULL WHERE id=?', [$user['id']]);
                return $this->message('Equipe de teste desvinculada.', $settingsPage);
            }
            if ($action === 'disable') {
                sql($db,"UPDATE accounts SET active=0,team=NULL WHERE id=? AND role='leader'", [(int)($input['id'] ?? 0)]);
                return $this->message('Acesso do líder desativado.', $settingsPage);
            }
            if ($action === 'bind' || $action === 'leader') {
                $team = trim((string)($input['team'] ?? ''));
                if (!sql($db,'SELECT 1 FROM people WHERE team=? AND active=1 LIMIT 1', [$team])->fetchColumn()) {
                    throw new DomainException('Selecione uma equipe cadastrada.');
                }
                if ($action === 'bind') {
                    sql($db,'UPDATE accounts SET team=? WHERE id=?', [$team,$user['id']]);
                } else {
                    $badge = trim((string)($input['badge'] ?? ''));
                    $name = trim((string)($input['name'] ?? ''));
                    $pin = (string)($input['pin'] ?? '');
                    if (!badge($badge) || $name === '' || mb_strlen($name)>190 || !preg_match('/^[0-9]{6,12}$/D', $pin)) {
                        throw new DomainException('Informe crachá, nome e PIN de 6 a 12 números.');
                    }
                    if (str_starts_with($team,'responsavel:') && $team!=='responsavel:'.$badge) {
                        throw new DomainException('Use o crachá do responsável informado no Excel para esta equipe.');
                    }
                    $existing = sql($db,'SELECT id,role,active FROM accounts WHERE badge=?',[$badge])->fetch();
                    $hash = Hash::make($pin);
                    if ($existing && $existing['role']==='leader' && !$existing['active']) {
                        sql($db,'UPDATE accounts SET name=?,secret_hash=?,team=?,active=1 WHERE id=?',
                            [$name,$hash,$team,$existing['id']]);
                    } else {
                        sql($db,"INSERT INTO accounts (badge,name,secret_hash,role,team) VALUES (?,?,?,'leader',?)",
                            [$badge,$name,$hash,$team]);
                    }
                }
                return $this->message('Acesso da equipe configurado.', $settingsPage);
            }
            if ($action === 'recipients') {
                $addresses = array_values(array_unique(preg_split('/[\s,;]+/',trim((string)($input['recipients'] ?? '')), -1, PREG_SPLIT_NO_EMPTY)));
                if (count($addresses)>30) throw new DomainException('Informe até 30 destinatários.');
                foreach ($addresses as $address) {
                    if (!filter_var($address,FILTER_VALIDATE_EMAIL)) throw new DomainException('Há um endereço de e-mail inválido.');
                }
                DB::table('settings')->upsert(
                    ['name'=>'recipients','value'=>json_encode($addresses,JSON_THROW_ON_ERROR)],['name'],['value']
                );
                return $this->message('Destinatários atualizados para os próximos fechamentos.', $settingsPage);
            }
            if ($action === 'retry') {
                sendNotice($db,(int)($input['id'] ?? 0));
                return $this->message('Tentativa de envio concluída. Confira o status da chamada.', '?view=dashboard');
            }
        } catch (DomainException $error) {
            return $this->message($error->getMessage(), $settingsPage);
        } catch (PDOException $error) {
            if (in_array((int)($error->errorInfo[1] ?? 0),[1062,19],true)) return $this->message('O crachá ou a equipe já está vinculado a outro acesso.', $settingsPage);
            throw $error;
        }
        return redirect()->route('home',status:303);
    }

    private function dashboard(PDO $db, Request $request, array $teamLabels): array
    {
        $day = (string)($request->query('day') ?? date('Y-m-d'));
        $from = (string)($request->query('from') ?? date('Y-m-01'));
        $to = (string)($request->query('to') ?? date('Y-m-d'));
        $shift = (string)($request->query('shift') ?? '');
        if (!validDay($day)) $day=date('Y-m-d');
        if (!validDay($from) || !validDay($to) || $from>$to) {
            $from=date('Y-m-01');
            $to=date('Y-m-d');
        }
        $shiftWhere = $shift === '' ? '' : ' AND c.shift=?';
        $dailyArgs = $shift === '' ? [$day] : [$day,$shift];
        $rangeArgs = $shift === '' ? [$from,$to] : [$from,$to,$shift];
        $counts = sql($db,"SELECT a.status,COUNT(*) AS total FROM attendance a JOIN closures c ON c.id=a.closure_id
            WHERE c.call_day=? $shiftWhere GROUP BY a.status",$dailyArgs)->fetchAll(PDO::FETCH_KEY_PAIR);
        $history = sql($db,"SELECT c.call_day,c.shift,COUNT(DISTINCT c.id) AS teams,
            SUM(a.status='FALTA') AS faltas,SUM(a.status='ATESTADO') AS atestados
            FROM closures c JOIN attendance a ON a.closure_id=c.id
            WHERE c.call_day BETWEEN ? AND ? $shiftWhere GROUP BY c.call_day,c.shift ORDER BY c.call_day DESC,c.shift",$rangeArgs);
        $ranking = sql($db,"SELECT MAX(a.person_name) AS name,SUM(a.status='FALTA') AS faltas,
            SUM(a.status='ATESTADO') AS atestados,COUNT(*) AS total
            FROM attendance a JOIN closures c ON c.id=a.closure_id WHERE c.call_day BETWEEN ? AND ? $shiftWhere
            GROUP BY a.person_id HAVING faltas>0 ORDER BY faltas DESC,name LIMIT 50",$rangeArgs);
        $absent = sql($db,"SELECT a.person_name,a.area,a.status,c.shift,c.team
            FROM attendance a JOIN closures c ON c.id=a.closure_id
            WHERE c.call_day=? $shiftWhere AND a.status IN ('FALTA','ATESTADO') ORDER BY c.shift,a.area,a.person_name",$dailyArgs);
        $calls = sql($db,"SELECT c.* FROM closures c WHERE c.call_day=? $shiftWhere ORDER BY c.shift,c.team",$dailyArgs)->fetchAll();
        $expected = sql($db,'SELECT DISTINCT team,shift FROM people WHERE active=1 '.($shift===''?'':'AND shift=?').' ORDER BY shift,team',$shift===''?[]:[$shift])->fetchAll();
        $closed = [];
        foreach ($calls as $call) $closed[$call['team']][$call['shift']] = true;
        $availableShifts = $db->query('SELECT shift FROM people UNION SELECT shift FROM closures ORDER BY shift')->fetchAll(PDO::FETCH_COLUMN);
        $delivery = ['disabled'=>'Sem destinatários','pending'=>'Pendente','sending'=>'Em envio','sent'=>'Aceito pelo SMTP','failed'=>'Falhou'];
        return compact('day','from','to','shift','counts','history','ranking','absent','calls','expected','closed','availableShifts','delivery','teamLabels');
    }
}
