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
        $admin = Gate::allows('manage-attendance');
        $canView = Gate::allows('view-attendance');
        $canRegister = Gate::allows('register-accounts');
        $canCorrect = Gate::allows('correct-attendance');
        $canLaunch = $user && ($user['role']==='leader' || $admin);
        $views = array_filter([
            $canView ? 'dashboard' : null,
            $canView ? 'record' : null,
            $canRegister ? 'settings' : null,
            $canLaunch ? 'call' : null,
        ]);
        $requestedView = $request->query('view');
        $view = in_array($requestedView,$views,true) ? $requestedView : ($canView ? 'dashboard' : 'call');
        $flash = session('message');
        $teamLabels = $user ? teamNames($db) : [];
        $data = compact('user','admin','view','flash','teamLabels','canView','canRegister','canCorrect','canLaunch');
        if ($view==='settings') {
            $teams = sql($db,"SELECT DISTINCT team FROM people WHERE active=1 AND team<>'Sem líder cadastrado' ORDER BY team")->fetchAll(PDO::FETCH_COLUMN);
            $accounts = sql($db,"SELECT id,badge,name,team,role FROM accounts WHERE active=1 ORDER BY name")->fetchAll();
            $roles = $admin ? Account::ROLES : array_diff_key(Account::ROLES,['admin'=>true]);
            $recipients = $admin ? json_decode(sql($db,"SELECT value FROM settings WHERE name='recipients'")->fetchColumn() ?: '[]',true) : [];
            $section = $request->query('section', 'headcount');
            $section = $admin ? (in_array($section,['headcount','access','mail'],true) ? $section : 'headcount') : 'access';
            $activePeople = $admin ? DB::table('people')->where('active',true)->count() : 0;
            $data += compact('teams','accounts','roles','recipients','section','activePeople');
        } elseif ($view==='dashboard') {
            $data['dashboard'] = $this->dashboard($db,$request,$teamLabels) + compact('admin','canCorrect');
        } elseif ($view==='record') {
            $id = (int)$request->query('id');
            $closure = sql($db,'SELECT * FROM closures WHERE id=?',[$id])->fetch();
            abort_unless($closure,404);
            $punches = sql($db,'SELECT a.*,COALESCE(c.last_id,0) AS last_correction FROM attendance a
                LEFT JOIN (SELECT person_id,MAX(id) AS last_id FROM attendance_corrections WHERE closure_id=? GROUP BY person_id) c
                ON c.person_id=a.person_id WHERE a.closure_id=? ORDER BY a.person_name,a.person_id',[$id,$id])->fetchAll();
            $correctionHistory = sql($db,'SELECT c.*,a.person_name FROM attendance_corrections c
                JOIN attendance a ON a.closure_id=c.closure_id AND a.person_id=c.person_id
                WHERE c.closure_id=? ORDER BY c.id DESC',[$id])->fetchAll();
            $data += compact('closure','punches','correctionHistory');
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
            abort_unless($account->role==='leader' || $account->role==='admin',403);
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
        if ($action==='correct') {
            Gate::authorize('correct-attendance');
            return $this->correct($request,$user);
        }
        if ($action==='register') {
            Gate::authorize('register-accounts');
            return $this->register($request,$user);
        }
        Gate::authorize('manage-attendance');
        return $this->manage($request,$db,$user,$action,$input);
    }

    private function register(Request $request, array $user): RedirectResponse
    {
        $section = '?view=settings&section=access';
        $allowed = $user['role']==='admin' ? Account::ROLES : array_diff_key(Account::ROLES,['admin'=>true]);
        $values = $request->validate([
            'badge'=>'required|string|regex:/^[0-9]{1,20}$/D',
            'name'=>'required|string|max:190',
            'role'=>['required',\Illuminate\Validation\Rule::in(array_keys($allowed))],
            'pin'=>'required|string|max:72',
            'team'=>'nullable|string|max:190',
        ]);
        $role = $values['role'];
        $secret = $values['pin'];
        $team = null;
        if ($role==='leader') {
            if (!preg_match('/^[0-9]{6,12}$/D',$secret)) return $this->message('Para líder, informe um PIN de 6 a 12 números.',$section);
            $team = $values['team'] ?? null;
            if (!$team || !DB::table('people')->where('team',$team)->where('active',true)->exists()) {
                return $this->message('Selecione uma equipe ativa para o líder.',$section);
            }
            if (str_starts_with($team,'responsavel:') && $team!=='responsavel:'.$values['badge']) {
                return $this->message('Use o crachá do responsável informado no Excel.',$section);
            }
        } elseif (strlen($secret)<12 || strlen($secret)>72) {
            return $this->message('Informe uma senha de 12 a 72 caracteres para este perfil.',$section);
        }
        try {
            DB::transaction(function () use ($values,$role,$secret,$team,$user): void {
                $existing = Account::where('badge',$values['badge'])->lockForUpdate()->first();
                if ($existing && ($existing->active || $existing->role!==$role || $user['role']!=='admin')) {
                    throw new DomainException('Já existe um cadastro com esse crachá.');
                }
                $account = $existing ?? new Account(['badge'=>$values['badge']]);
                $account->fill(['name'=>$values['name'],'role'=>$role,'team'=>$team,
                    'secret_hash'=>Hash::make($secret),'active'=>true])->save();
            },3);
        } catch (DomainException $error) {
            return $this->message($error->getMessage(),$section);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $error) {
            return $this->message('Já existe um cadastro com esse crachá ou equipe.',$section);
        }
        return $this->message('Usuário cadastrado.',$section);
    }

    private function correct(Request $request, array $user): RedirectResponse
    {
        $values = $request->validate([
            'id'=>'required|integer|min:1','person_id'=>'required|integer|min:1',
            'last_correction'=>'required|integer|min:0',
            'status'=>['required',\Illuminate\Validation\Rule::in(array_keys(STATUSES))],
            'reason'=>'required|string|max:500',
        ]);
        $back = '?view=record&id='.$values['id'];
        try {
            DB::transaction(function () use ($values,$user): void {
                $punch = DB::table('attendance')->where('closure_id',$values['id'])
                    ->where('person_id',$values['person_id']);
                $current = (clone $punch)->lockForUpdate()->first();
                abort_unless($current,404);
                $latest = DB::table('attendance_corrections')->where('closure_id',$values['id'])
                    ->where('person_id',$values['person_id'])->orderByDesc('id')->lockForUpdate()->value('id');
                if ((int)$latest!==(int)$values['last_correction']) {
                    throw new DomainException('Esse lançamento foi corrigido por outro usuário. Confira o histórico antes de editar.');
                }
                if ($current->status===$values['status']) throw new DomainException('Selecione uma situação diferente para corrigir.');
                $punch->update(['status'=>$values['status']]);
                DB::table('attendance_corrections')->insert([
                    'closure_id'=>$values['id'],'person_id'=>$values['person_id'],'author_id'=>$user['id'],
                    'author_name'=>$user['name'],'previous_status'=>$current->status,'new_status'=>$values['status'],
                    'reason'=>$values['reason'],'corrected_at'=>gmdate('Y-m-d H:i:s'),
                ]);
            },3);
        } catch (DomainException $error) {
            return $this->message($error->getMessage(),$back);
        }
        return $this->message('Correção registrada no histórico.',$back);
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
            'bind','unbind','disable' => 'access',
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
            if ($action === 'bind') {
                $team = trim((string)($input['team'] ?? ''));
                if (!sql($db,'SELECT 1 FROM people WHERE team=? AND active=1 LIMIT 1', [$team])->fetchColumn()) {
                    throw new DomainException('Selecione uma equipe cadastrada.');
                }
                sql($db,'UPDATE accounts SET team=? WHERE id=?', [$team,$user['id']]);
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
        $dailyRows = sql($db,"SELECT c.shift,a.status,COUNT(*) AS total FROM attendance a JOIN closures c ON c.id=a.closure_id
            WHERE c.call_day=? $shiftWhere GROUP BY c.shift,a.status ORDER BY c.shift",$dailyArgs)->fetchAll();
        $counts = [];
        $byShift = [];
        foreach ($dailyRows as $row) {
            $total = (int)$row['total'];
            $counts[$row['status']] = ($counts[$row['status']] ?? 0) + $total;
            $byShift[$row['shift']][$row['status']] = $total;
        }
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
        $shiftClosures = array_count_values(array_column($calls,'shift'));
        $pending = [];
        if ($day===date('Y-m-d')) {
            foreach ($expected as $team) {
                if (!isset($closed[$team['team']][$team['shift']])) {
                    $pending[$team['shift']] = ($pending[$team['shift']] ?? 0) + 1;
                }
            }
        }
        $onepageShifts = array_keys($byShift + $shiftClosures + $pending);
        sort($onepageShifts,SORT_NATURAL);
        $onepage = [
            'day'=>$day,
            'shift'=>$shift,
            'present'=>$counts['PRESENTE'] ?? 0,
            'absent'=>($counts['FALTA'] ?? 0) + ($counts['ATESTADO'] ?? 0),
            'faltas'=>$counts['FALTA'] ?? 0,
            'atestados'=>$counts['ATESTADO'] ?? 0,
            'folgas'=>$counts['FOLGA'] ?? 0,
            'closed'=>count($calls),
            'pending'=>$day===date('Y-m-d') ? array_sum($pending) : null,
            'breakdown'=>array_map(fn($item)=>[
                'shift'=>(string)$item,
                'present'=>$byShift[$item]['PRESENTE'] ?? 0,
                'faltas'=>$byShift[$item]['FALTA'] ?? 0,
                'atestados'=>$byShift[$item]['ATESTADO'] ?? 0,
                'closed'=>$shiftClosures[$item] ?? 0,
            ],$onepageShifts),
        ];
        $availableShifts = $db->query('SELECT shift FROM people UNION SELECT shift FROM closures ORDER BY shift')->fetchAll(PDO::FETCH_COLUMN);
        $delivery = ['disabled'=>'Sem destinatários','pending'=>'Pendente','sending'=>'Em envio','sent'=>'Aceito pelo SMTP','failed'=>'Falhou'];
        return compact('day','from','to','shift','counts','history','ranking','absent','calls','expected','closed','availableShifts','delivery','teamLabels','onepage');
    }
}
