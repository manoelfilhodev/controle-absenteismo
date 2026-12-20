<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Support\ClientContext;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PDO;
use PDOException;

class AttendanceController
{
    private const CALENDAR_TYPES = [
        'normal'=>'Operação normal',
        'holiday'=>'Feriado',
        'special'=>'Operação especial',
        'closed'=>'Sem operação',
    ];

    public function index(Request $request)
    {
        $db = DB::connection()->getPdo();
        $context = app(ClientContext::class);
        $client = $context->current();
        $account = $request->user();
        if ($account?->must_change_password) {
            return response()->view('first-access',['account'=>$account])->header('Cache-Control','no-store');
        }
        $master = (bool)$context->authorizedMaster($request);
        $clientOptions = !$account ? $context->clients() : collect();
        $user = $account?->active ? $account->toArray() : false;
        $admin = Gate::allows('manage-attendance');
        $canView = Gate::allows('view-attendance');
        $canRegister = Gate::allows('register-accounts');
        $canCorrect = Gate::allows('correct-attendance');
        $canSchedule = Gate::allows('schedule-leave');
        $canHeadcount = Gate::allows('manage-headcount');
        $canLaunch = $user && !empty($user['team']);
        $canInspectCall = $user && ($master || in_array($user['role'],['coordinator','supervisor'],true));
        $views = array_filter([
            $canView ? 'dashboard' : null,
            $canView ? 'record' : null,
            $canView ? 'report' : null,
            $user ? 'calendar' : null,
            ($canCorrect || $canHeadcount) ? 'teams' : null,
            $canSchedule ? 'leave' : null,
            $canRegister ? 'settings' : null,
            ($canLaunch || $canInspectCall) ? 'call' : null,
            $master ? 'clients' : null,
        ]);
        $requestedView = $request->query('view');
        if ($requestedView==='teams' && $user) abort_unless($canCorrect || $canHeadcount,403);
        if ($requestedView==='report' && $user) Gate::authorize('view-attendance');
        if ($requestedView==='leave' && $user) Gate::authorize('schedule-leave');
        $view = in_array($requestedView,$views,true) ? $requestedView : ($canView ? 'dashboard' : 'call');
        $flash = session('message');
        $teamLabels = $user ? teamNames($db) : [];
        $data = compact('user','admin','view','flash','teamLabels','canView','canRegister','canCorrect','canSchedule','canLaunch','canInspectCall','canHeadcount','client','clientOptions','master');
        if ($view==='clients') {
            $data['clients'] = $context->clients();
        } elseif ($view==='settings') {
            $teams = sql($db,"SELECT DISTINCT team FROM people WHERE active=1 AND team<>'Sem líder cadastrado' ORDER BY team")->fetchAll(PDO::FETCH_COLUMN);
            $accounts = sql($db,"SELECT id,badge,name,team,role,must_change_password FROM accounts WHERE active=1 ORDER BY name")->fetchAll();
            $roles = $admin ? Account::ROLES : array_diff_key(Account::ROLES,['admin'=>true]);
            $recipients = $admin ? json_decode(sql($db,"SELECT value FROM settings WHERE name='recipients'")->fetchColumn() ?: '[]',true) : [];
            $section = $request->query('section', 'headcount');
            $allowedSections = $admin ? ['headcount','third-party','access','mail'] : ['headcount','third-party','access'];
            $section = in_array($section,$allowedSections,true) ? $section : 'headcount';
            $masterBadge = $admin ? $context->master()?->badge : null;
            $mailSetup = $admin ? smtpSetupProblem() : null;
            $alertLimit = $admin ? absenceAlertLimit($db) : 0;
            $activePeople = $canHeadcount ? DB::table('people')->where('active',true)->count() : 0;
            $thirdPartyPeople = $canHeadcount ? DB::table('people')->where('active',true)->whereNotNull('provider_id')->count() : 0;
            $data += compact('teams','accounts','roles','recipients','section','activePeople','alertLimit','thirdPartyPeople','masterBadge','mailSetup');
            if ($section==='third-party') {
                $providers = DB::table('providers')->orderBy('name')->get();
                $provider = $providers->firstWhere('id',(int)$request->query('provider')) ?? $providers->first();
                $providerPeople = $provider ? DB::table('people')->where('provider_id',$provider->id)->where('active',true)
                    ->orderBy('name')->orderBy('id')->paginate(30)->withQueryString() : null;
                $data += compact('providers','provider','providerPeople');
            }
        } elseif ($view==='leave') {
            $data['leavePage'] = $this->leavePage($request,$teamLabels);
        } elseif ($view==='teams') {
            $data['teamsPage'] = $this->teams($request,$teamLabels,Gate::allows('transfer-team'),$canHeadcount);
        } elseif ($view==='calendar') {
            $data['calendarPage'] = $this->calendarPage($request) + compact('canHeadcount');
        } elseif ($view==='report') {
            $data['report'] = $this->attendanceReport($request,$teamLabels) + compact('canCorrect');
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
            $callTeams = $canInspectCall ? sql($db,'SELECT DISTINCT team FROM people WHERE active=1 ORDER BY team')->fetchAll(PDO::FETCH_COLUMN) : [];
            $selectedTeam = $user['team'] ?? '';
            if ($canInspectCall) {
                $requestedTeam = $request->query('team');
                $selectedTeam = in_array($requestedTeam,$callTeams,true)
                    ? $requestedTeam : (in_array($selectedTeam,$callTeams,true) ? $selectedTeam : ($callTeams[0] ?? ''));
            }
            $canSubmitCall = $canLaunch && $selectedTeam!=='' && $selectedTeam===$user['team'];
            $shifts = sql($db,'SELECT DISTINCT shift FROM people WHERE team=? AND active=1 ORDER BY shift',[$selectedTeam])->fetchAll(PDO::FETCH_COLUMN);
            $shift = in_array($request->query('shift'),$shifts,true) ? $request->query('shift') : ($shifts[0] ?? '');
            $people = shiftRoster($db,['team'=>$selectedTeam],$shift,$day);
            $closed = sql($db,'SELECT id,author_name,saved_at FROM closures WHERE call_day=? AND team=? AND shift=?',[$day,$selectedTeam,$shift])->fetch();
            $calendarEvent = $this->calendarEvent(DB::table('settings')->where('name','calendar:'.$day)->value('value'));
            $data += compact('day','days','shift','shifts','people','closed','callTeams','selectedTeam','canSubmitCall','calendarEvent');
        }
        return response()->view('home',$data)->header('Cache-Control','no-store');
    }

    public function template(Request $request)
    {
        return headcountTemplate($request->boolean('terceiros'));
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

        if ($action==='finish-first-access') return $this->finishFirstAccess($request,$account);
        if ($account->must_change_password) abort(403);
        if ($action==='reset-account-password') {
            Gate::authorize('manage-attendance');
            return $this->resetAccountPassword($request,$account);
        }

        if (in_array($action,['create-client','switch-client','reset-client'],true)) {
            return $this->masterAction($request,$action);
        }

        $db = DB::connection()->getPdo();
        $user = $account->toArray();
        if ($action === 'save') {
            abort_unless($account->team,403);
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
        if (in_array($action,['save-calendar-day','remove-calendar-day'],true)) {
            Gate::authorize('manage-headcount');
            return $this->saveCalendarDay($request,$action);
        }
        if ($action==='reassign-person') {
            Gate::authorize('transfer-team');
            return $this->reassignPerson($request);
        }
        if ($action==='edit-person') {
            Gate::authorize('manage-headcount');
            return $this->editPerson($request);
        }
        if ($action==='transfer-team') {
            Gate::authorize('transfer-team');
            return $this->transferTeam($request);
        }
        if ($action==='correct') {
            Gate::authorize('correct-attendance');
            return $this->correct($request,$user);
        }
        if (in_array($action,['schedule-leave','cancel-leave'],true)) {
            Gate::authorize('schedule-leave');
            return $this->manageLeave($request,$user,$action);
        }
        if ($action==='register') {
            Gate::authorize('register-accounts');
            return $this->register($request,$user);
        }
        Gate::authorize(in_array($action,['import','import-third','provider'],true) ? 'manage-headcount' : 'manage-attendance');
        return $this->manage($request,$db,$user,$action,$input);
    }

    private function masterAction(Request $request, string $action): RedirectResponse
    {
        $context = app(ClientContext::class);
        $master = $context->authorizedMaster($request);
        abort_unless($master,403);
        $back = '?view=clients';
        if ($action==='switch-client') {
            $values = $request->validate(['target_client'=>'required|integer|min:1']);
            $client = $context->central()->table('client_registry')->where('id',$values['target_client'])->where('ready',true)->firstOrFail();
            $context->activate($client);
            Auth::login($context->localMaster($master));
            $request->session()->put('credential_version',hash('sha256',Auth::user()->secret_hash));
            $request->session()->put('client_id',$client->id);
            return $this->message('Cliente selecionado.',$back);
        }
        if ($action==='create-client') {
            $values = $request->validate(['client_name'=>'required|string|max:100']);
            $slug = Str::slug($values['client_name']);
            if ($slug==='' || strlen($slug)>100) return $this->message('Informe um nome válido para o cliente.',$back);
            $central = $context->central();
            $existing = $central->table('client_registry')->where('slug',$slug)->first();
            if ($existing?->ready) return $this->message('Já existe um cliente com esse nome.',$back);
            try {
                $id = $existing?->id ?? $central->table('client_registry')->insertGetId([
                    'name'=>$values['client_name'],'slug'=>$slug,'is_primary'=>false,'ready'=>false,
                ]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException $error) {
                return $this->message('Já existe um cadastro com esse nome.',$back);
            }
            $lock = fopen(storage_path('framework/cache/data/client-'.$id.'.lock'),'c');
            if (!$lock) return $this->message('Não foi possível iniciar a preparação do cliente.',$back);
            if (!flock($lock,LOCK_EX | LOCK_NB)) {
                fclose($lock);
                return $this->message('A base deste cliente já está sendo preparada.',$back);
            }
            $formerClient = $context->current();
            try {
                $client = $central->table('client_registry')->where('id',$id)->firstOrFail();
                if ($client->ready) return $this->message('Esse cliente já está disponível.',$back);
                $context->activate($client);
                // A base só fica disponível para login depois do provisionamento completo.
                // Uma tentativa interrompida pode deixar tabelas vazias criadas pela metade.
                $schema = Schema::connection('tenant_runtime');
                foreach (['attendance_corrections','attendance','closures','planned_leaves','people','providers','accounts','settings','migrations'] as $table) {
                    $schema->dropIfExists($table);
                }
                $exit = $context->migrateCurrent();
                if ($exit!==0) throw new DomainException('A base do cliente não pôde ser preparada.');
                $context->localMaster($master);
                $central->table('client_registry')->where('id',$id)->update(['ready'=>true]);
            } catch (\Throwable $error) {
                report($error);
                return $this->message('Não foi possível preparar a base. Confira os logs e tente novamente.',$back);
            } finally {
                $context->activate($formerClient);
                flock($lock,LOCK_UN);
                fclose($lock);
            }
            return $this->message('Cliente criado. Selecione-o para cadastrar a equipe.',$back);
        }

        $values = $request->validate([
            'reset_client_id'=>'required|integer','confirm_client'=>'required|string|max:100',
            'master_password'=>'required|string|max:72',
            'reset_scope'=>'required|in:calls,periods,headcount,own,third',
        ]);
        $current = $context->current();
        if ((int)$values['reset_client_id']!==(int)$current->id || $values['confirm_client']!==$current->name) {
            return $this->message('Confirme o nome exato do cliente selecionado.',$back);
        }
        $limitKey = 'client-reset:'.$master->id;
        if (RateLimiter::tooManyAttempts($limitKey,5)) return $this->message('Aguarde alguns minutos para tentar novamente.',$back);
        RateLimiter::hit($limitKey,300);
        if (!Hash::check($values['master_password'],$master->secret_hash)) {
            return $this->message('Senha mestre incorreta.',$back);
        }
        $scope = $values['reset_scope'];
        if (in_array($scope,['own','third'],true)) {
            $active = DB::table('people')->where('active',true);
            $affected = ($scope==='own' ? $active->whereNull('provider_id') : $active->whereNotNull('provider_id'))
                ->update(['active'=>false]);
            RateLimiter::clear($limitKey);
            $group = $scope==='own' ? 'próprios' : 'terceiros';
            $removed = $affected===1 ? ' cadastro retirado' : ' cadastros retirados';
            return $this->message(ucfirst($group).' em '.$current->name.'. '.$affected.$removed.' do quadro ativo.',$back);
        }
        DB::transaction(function () use ($scope): void {
            DB::table('attendance_corrections')->delete();
            DB::table('attendance')->delete();
            DB::table('closures')->delete();
            if ($scope==='periods' || $scope==='headcount') {
                DB::table('planned_leaves')->delete();
            }
            if ($scope==='headcount') {
                DB::table('people')->delete();
                DB::table('accounts')->whereNotNull('team')->update(['team'=>null]);
                DB::table('settings')->where('name','team_names')->orWhere('name','like','leader:%')->delete();
            }
        },3);
        RateLimiter::clear($limitKey);
        $removed = match ($scope) {
            'calls' => 'Chamadas e correções apagadas',
            'periods' => 'Chamadas, correções, férias e afastamentos apagados',
            'headcount' => 'Chamadas, correções, períodos do RH e headcount apagados',
        };
        return $this->message($removed.' para '.$current->name.'. Os acessos foram preservados.',$back);
    }

    private function register(Request $request, array $user): RedirectResponse
    {
        $section = '?view=settings&section=access';
        $allowed = $user['role']==='admin' ? Account::ROLES : array_diff_key(Account::ROLES,['admin'=>true]);
        $values = $request->validate([
            'badge'=>'required|string|regex:/^[0-9]{1,20}$/D',
            'name'=>'required|string|max:190',
            'role'=>['required',\Illuminate\Validation\Rule::in(array_keys($allowed))],
            'team'=>'nullable|string|max:190',
        ]);
        $role = $values['role'];
        $team = $values['team'] ?? null;
        if ($role==='analyst' && $team===null) {
            return $this->message('Selecione uma equipe ativa para este perfil.',$section);
        }
        try {
            DB::transaction(function () use ($values,$role,$team,$user): void {
                if ($team!==null) {
                    $roster = DB::table('people')->where('team',$team)->where('active',true)
                        ->orderBy('id')->lockForUpdate()->get(['id']);
                    if ($roster->isEmpty()) {
                        throw new DomainException('Selecione uma equipe ativa para este perfil.');
                    }

                    if ($role!=='analyst') {
                        $expectedBadge = $this->teamResponsibleBadge($team);
                        if ($expectedBadge!==null && $expectedBadge!==$values['badge']) {
                            throw new DomainException('Cadastre o usuário sem equipe e depois use Trocar responsável na tela Equipes.');
                        }
                    }
                }
                $existing = Account::where('badge',$values['badge'])->lockForUpdate()->first();
                if ($existing && ($existing->active || $existing->role!==$role || $user['role']!=='admin')) {
                    throw new DomainException('Já existe um cadastro com esse crachá.');
                }
                $account = $existing ?? new Account(['badge'=>$values['badge']]);
                $account->fill(['name'=>$values['name'],'role'=>$role,'team'=>$team,
                    'secret_hash'=>Hash::make($values['badge']),'must_change_password'=>true,'active'=>true])->save();
            },3);
        } catch (DomainException $error) {
            return $this->message($error->getMessage(),$section);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $error) {
            return $this->message('Já existe um cadastro com esse crachá ou equipe.',$section);
        }
        return $this->message('Usuário cadastrado. A senha inicial é o número do crachá.',$section);
    }

    private function finishFirstAccess(Request $request, Account $account): RedirectResponse
    {
        abort_unless($account->must_change_password,403);
        $values = $request->validate(['password'=>'required|string|min:12|max:72|confirmed']);
        $password = $values['password'];
        if (strlen($password)>72 || $password===$account->badge || Hash::check($password,$account->secret_hash)) {
            return $this->message('Escolha uma senha diferente da temporária e do crachá, com até 72 bytes.');
        }
        $nextHash = Hash::make($password);
        $changed = Account::whereKey($account->id)->where('active',true)->where('must_change_password',true)
            ->where('secret_hash',$account->secret_hash)
            ->update(['secret_hash'=>$nextHash,'must_change_password'=>false]);
        if ($changed!==1) return $this->message('A senha já foi alterada. Entre novamente.');
        $request->session()->put('credential_version',hash('sha256',$nextHash));
        $request->session()->regenerate(true);
        return $this->message('Senha atualizada.');
    }

    private function resetAccountPassword(Request $request, Account $actor): RedirectResponse
    {
        $values = $request->validate(['id'=>'required|integer|min:1','temporary_password'=>'required|string|min:12|max:72']);
        $target = Account::whereKey($values['id'])->where('active',true)->firstOrFail();
        $context = app(ClientContext::class);
        abort_if($target->id===$actor->id || $target->badge===$context->master()?->badge,403);
        abort_if($target->role==='admin' && !$context->authorizedMaster($request),403);
        $temporary = $values['temporary_password'];
        $back = '?view=settings&section=access';
        if (strlen($temporary)>72 || $temporary===$target->badge || Hash::check($temporary,$target->secret_hash)) {
            return $this->message('Use uma senha temporária diferente do crachá e da senha atual, com até 72 bytes.',$back);
        }
        $changed = Account::whereKey($target->id)->where('active',true)->where('secret_hash',$target->secret_hash)
            ->update(['secret_hash'=>Hash::make($temporary),'must_change_password'=>true]);
        if ($changed!==1) return $this->message('O cadastro foi alterado. Abra a lista e tente novamente.',$back);
        return $this->message('Senha redefinida. O usuário deverá trocá-la na próxima entrada.',$back);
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
        if (Auth::check()) return redirect()->route('home',status:303);
        $context = app(ClientContext::class);
        $request->validate(['client'=>'nullable|string|max:100']);
        $client = $request->filled('client')
            ? $context->central()->table('client_registry')->where('slug',$request->input('client'))->where('ready',true)->first()
            : $context->current();
        if (!$client) return $this->message('Selecione um cliente disponível.');
        $keys = ['login:ip:'.$request->ip()=>40,'login:badge:'.$values['badge']=>10];
        foreach ($keys as $key=>$limit) {
            if (RateLimiter::tooManyAttempts($key,$limit)) {
                return $this->message('Muitas tentativas. Tente novamente em alguns minutos.');
            }
            RateLimiter::hit($key,300);
        }
        if (strlen($values['password'])>72) return $this->message('Crachá ou senha inválidos.');
        $master = $context->master();
        $isMaster = $master && $master->badge===$values['badge'] && Hash::check($values['password'],$master->secret_hash);
        $context->activate($client);
        if ($isMaster) {
            Auth::login($context->localMaster($master));
            $request->session()->put('master_id',$master->id);
        } else {
            if (!Auth::attempt(['badge'=>$values['badge'],'password'=>$values['password'],'active'=>true])) {
                return $this->message('Crachá ou senha inválidos para este cliente.');
            }
            $request->session()->forget('master_id');
        }
        $request->session()->put('client_id',$client->id);
        $request->session()->put('credential_version',hash('sha256',Auth::user()->secret_hash));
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
            'recipients','alert-limit','test-mail' => 'mail',
            'provider','import-third' => 'third-party',
            default => 'headcount',
        };
        $settingsPage = '?view=settings&section='.$section;
        try {
            if ($action==='provider') {
                $values = $request->validate(['provider_name'=>'required|string|max:150']);
                try {
                    $id = DB::table('providers')->insertGetId(['name'=>$values['provider_name']]);
                } catch (\Illuminate\Database\UniqueConstraintViolationException $error) {
                    return $this->message('Já existe uma empresa terceira com esse nome.',$settingsPage);
                }
                return $this->message('Empresa terceira cadastrada.',$settingsPage.'&provider='.$id);
            }
            if ($action==='import-third') {
                return $this->importThirdParty($request,$db,$settingsPage);
            }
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
                    $reserved = array_values(array_filter(array_keys($people),fn($key)=>preg_match('/^chapa:[89][0-9]{12}$/D',$key)));
                    foreach (array_chunk($reserved,250) as $chunk) {
                        $own = DB::table('people')->whereNull('provider_id')->whereIn('source_key',$chunk)->count();
                        if ($own!==count($chunk)) throw new DomainException('A planilha contém uma chapa reservada para terceiros.');
                    }
                    DB::table('people')->whereNull('provider_id')->update(['active'=>false]);
                    $fields = ['source_key','name','team','shift','area'];
                    $metadata = array_intersect_key(reset($people), array_flip(['admitted_on','job_title']));
                    $records = array_map(
                        fn($person)=>array_combine($fields,array_slice($person,0,5)) + ['active'=>true,
                            'person_badge'=>str_starts_with($person[0],'chapa:') ? substr($person[0],6) : null]
                            + array_intersect_key($person,$metadata),
                        array_values($people)
                    );
                    foreach (array_chunk($records,250) as $chunk) {
                        DB::table('people')->upsert($chunk,['source_key'],['name','team','shift','area','active','person_badge',...array_keys($metadata)]);
                    }
                    $this->updateTeamNames($db,$teamNames);
                }, 3);
                return $this->message(count($people).' colaboradores ativos importados.', $settingsPage);
            }
            if ($action === 'unbind') {
                sql($db,'UPDATE accounts SET team=NULL WHERE id=?', [$user['id']]);
                return $this->message('Equipe de teste desvinculada.', $settingsPage);
            }
            if ($action === 'disable') {
                sql($db,"UPDATE accounts SET active=0,team=NULL WHERE id=? AND role IN ('leader','analyst')", [(int)($input['id'] ?? 0)]);
                return $this->message('Acesso do usuário desativado.', $settingsPage);
            }
            if ($action === 'bind') {
                $team = trim((string)($input['team'] ?? ''));
                if (!sql($db,'SELECT 1 FROM people WHERE team=? AND active=1 LIMIT 1', [$team])->fetchColumn()) {
                    throw new DomainException('Selecione uma equipe cadastrada.');
                }
                sql($db,'UPDATE accounts SET team=? WHERE id=?', [$team,$user['id']]);
                return $this->message('Acesso da equipe configurado.', $settingsPage);
            }
            if ($action === 'alert-limit') {
                $values = $request->validate(['absence_alert_limit'=>'required|integer|min:1|max:20']);
                DB::table('settings')->upsert(
                    ['name'=>'absence_alert_limit','value'=>(string)$values['absence_alert_limit']],['name'],['value']
                );
                return $this->message('Limite de faltas atualizado.',$settingsPage);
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
            if ($action==='test-mail') {
                $values = $request->validate(['test_recipient'=>'required|email|max:190']);
                try {
                    sendAttendanceMail([$values['test_recipient']],'Teste de e-mail | Controle de Absenteísmo',
                        'Mensagem de teste do envio de avisos do Controle de Absenteísmo.');
                } catch (\Throwable $error) {
                    return $this->message(smtpFailure($error),$settingsPage);
                }
                return $this->message('E-mail de teste aceito pelo servidor SMTP. Confira a caixa de entrada e o spam.',$settingsPage);
            }
            if ($action === 'retry') {
                $id = (int)($input['id'] ?? 0);
                $call = sql($db,'SELECT delivery FROM closures WHERE id=?',[$id])->fetch();
                abort_unless($call,404);
                $recipients = sql($db,"SELECT value FROM settings WHERE name='recipients'")->fetchColumn() ?: '[]';
                if ($call['delivery']==='disabled' && $recipients==='[]') return $this->message('Cadastre os destinatários na aba Notificações.',$settingsPage);
                sql($db,"UPDATE closures SET delivery='pending',recipients=? WHERE id=? AND delivery='disabled'",[$recipients,$id]);
                sendNotice($db,$id);
                $result = sql($db,'SELECT delivery,delivery_error FROM closures WHERE id=?',[$id])->fetch();
                return $this->message($result['delivery_error'] ?: 'Envio: '.($result['delivery']==='sent'?'aceito pelo SMTP.':'consulte o status na chamada.'), '?view=dashboard');
            }
        } catch (DomainException $error) {
            return $this->message($error->getMessage(), $settingsPage);
        } catch (PDOException $error) {
            if (in_array((int)($error->errorInfo[1] ?? 0),[1062,19],true)) return $this->message('O crachá ou a equipe já está vinculado a outro acesso.', $settingsPage);
            throw $error;
        }
        return redirect()->route('home',status:303);
    }

    private function importThirdParty(Request $request, PDO $db, string $settingsPage): RedirectResponse
    {
        $values = $request->validate(['provider_id'=>'required|integer|min:1','roster'=>'required|file|max:4882']);
        $provider = DB::table('providers')->where('id',$values['provider_id'])->firstOrFail();
        $file = $request->file('roster');
        if (!$file->isValid() || strtolower($file->getClientOriginalExtension())!=='xlsx') {
            return $this->message('Selecione a planilha de terceiros em formato .xlsx.',$settingsPage.'&provider='.$provider->id);
        }
        try {
            [$people,$teamNames] = parseHeadcount(spreadsheetRows($file->getPathname()),(int)$provider->id);
        } catch (\PhpOffice\PhpSpreadsheet\Reader\Exception $error) {
            return $this->message('Não foi possível abrir o Excel. Confira o arquivo .xlsx.',$settingsPage.'&provider='.$provider->id);
        }
        $new = DB::transaction(function () use ($db,$provider,$people,$teamNames): int {
            DB::table('providers')->where('id',$provider->id)->lockForUpdate()->firstOrFail();
            $registered = DB::table('people')->where('provider_id',$provider->id)
                ->get(['id','name','admitted_on'])->groupBy(fn($person)=>spreadsheetKey($person->name));
            $incoming = collect($people)->groupBy(fn($person)=>spreadsheetKey($person[1]));
            $new = 0;
            foreach ($people as $person) {
                [$key,$name,$team,$shift,$area] = $person;
                $record = ['source_key'=>$key,'name'=>$name,'team'=>$team,'shift'=>$shift,'area'=>$area,'active'=>true,
                    'provider_id'=>$provider->id] + array_intersect_key($person,['admitted_on'=>true,'job_title'=>true]);
                $normalizedName = spreadsheetKey($name);
                $candidates = $registered->get($normalizedName,collect());
                $date = $person['admitted_on'] ?? null;
                $singleIncoming = $incoming[$normalizedName]->count()===1;
                $matches = $date===null ? $candidates : $candidates->whereStrict('admitted_on',$date);
                if ($date!==null && $matches->isEmpty() && $candidates->containsStrict('admitted_on',null)) {
                    if ($candidates->count()!==1 || !$singleIncoming) {
                        throw new DomainException('Há cadastros de '.$name.' sem data de admissão. Confira os homônimos antes de importar.');
                    }
                    $matches = $candidates;
                }
                if ($matches->count()>1 || ($date===null && !$singleIncoming)) {
                    throw new DomainException('Informe datas de admissão distintas para os homônimos de '.$name.'.');
                }
                if ($current = $matches->first()) {
                    unset($record['source_key']);
                    if ($date===null) unset($record['admitted_on']);
                    DB::table('people')->where('id',$current->id)->update($record);
                    continue;
                }
                $id = DB::table('people')->insertGetId($record);
                $tail = str_pad((string)$id,12,'0',STR_PAD_LEFT);
                $badge = '9'.$tail;
                if (DB::table('people')->where('person_badge',$badge)->exists()) {
                    $badge = '8'.$tail;
                }
                DB::table('people')->where('id',$id)->update(['person_badge'=>$badge]);
                $new++;
            }
            $this->updateTeamNames($db,$teamNames);
            return $new;
        },3);
        return $this->message($new.' crachás gerados e '.(count($people)-$new).' cadastros atualizados.',
            $settingsPage.'&provider='.$provider->id);
    }

    private function updateTeamNames(PDO $db, array $teamNames): void
    {
        if (!$teamNames) return;
        DB::table('settings')->upsert(
            ['name'=>'team_names','value'=>json_encode($teamNames + teamNames($db),JSON_THROW_ON_ERROR)],['name'],['value']
        );
        foreach (array_keys($teamNames) as $teamId) {
            if (DB::table('settings')->where('name',$this->teamLeaderKey($teamId))->lockForUpdate()->first()) {
                continue;
            }
            Account::where('badge',substr($teamId,strlen('responsavel:')))
                ->where('active',true)->where('role','leader')->update(['team'=>$teamId]);
        }
    }

    private function leavePage(Request $request, array $teamLabels): array
    {
        $query = $request->query('q','');
        $query = is_string($query) ? mb_substr(trim($query),0,120) : '';
        $active = DB::table('people')->where('active',true);
        if ($query!=='') {
            $search = '%'.$query.'%';
            $active->where(fn($builder)=>$builder->whereLike('name',$search)->orWhereLike('person_badge',$search)->orWhereLike('area',$search));
        }
        $people = $active->orderBy('name')->orderBy('id')->limit(100)->get(['id','name','person_badge','team','shift']);
        $periods = DB::table('planned_leaves as periods')
            ->join('people','people.id','=','periods.person_id')
            ->join('accounts','accounts.id','=','periods.created_by')
            ->select('periods.*','people.name','people.person_badge','accounts.name as author')
            ->orderByDesc('periods.starts_on')->orderByDesc('periods.id')->paginate(25)->withQueryString();
        return compact('people','periods','query','teamLabels');
    }

    private function manageLeave(Request $request, array $user, string $action): RedirectResponse
    {
        $back = '?view=leave';
        if ($action==='cancel-leave') {
            $values = $request->validate(['leave_id'=>'required|integer|min:1']);
            $period = DB::table('planned_leaves')->where('id',$values['leave_id'])->firstOrFail();
            DB::transaction(function () use ($period,$user): void {
                DB::table('people')->where('id',$period->person_id)->lockForUpdate()->firstOrFail();
                DB::table('planned_leaves')->where('id',$period->id)->whereNull('cancelled_at')->update([
                    'cancelled_at'=>gmdate('Y-m-d H:i:s'),'cancelled_by'=>$user['id'],
                ]);
            },3);
            return $this->message('Período cancelado para próximas chamadas.',$back);
        }

        $values = $request->validate([
            'person_id'=>'required|integer|min:1',
            'leave_status'=>'required|in:FERIAS,AFASTAMENTO',
            'starts_on'=>'required|date_format:Y-m-d',
            'returns_on'=>'required|date_format:Y-m-d|after:starts_on',
        ]);
        try {
            DB::transaction(function () use ($values,$user): void {
                DB::table('people')->where('id',$values['person_id'])->where('active',true)->lockForUpdate()->firstOrFail();
                $overlap = DB::table('planned_leaves')->where('person_id',$values['person_id'])
                    ->whereNull('cancelled_at')->where('starts_on','<',$values['returns_on'])
                    ->where('returns_on','>',$values['starts_on'])->exists();
                if ($overlap) throw new DomainException('Já existe um período que coincide com essas datas.');
                DB::table('planned_leaves')->insert([
                    'person_id'=>$values['person_id'],'status'=>$values['leave_status'],'starts_on'=>$values['starts_on'],
                    'returns_on'=>$values['returns_on'],'created_by'=>$user['id'],'created_at'=>gmdate('Y-m-d H:i:s'),
                ]);
            },3);
        } catch (DomainException $error) {
            return $this->message($error->getMessage(),$back);
        }
        return $this->message('Período registrado. Ele será aplicado às chamadas que ainda não fecharam.',$back);
    }

    private function teamLeaderKey(string $team): string
    {
        return 'leader:'.substr(hash('sha256',$team),0,32);
    }

    private function teamResponsibleBadge(string $team): ?string
    {
        return DB::table('settings')->where('name',$this->teamLeaderKey($team))->value('value')
            ?? (str_starts_with($team,'responsavel:') ? substr($team,strlen('responsavel:')) : null);
    }

    private function transferTeam(Request $request): RedirectResponse
    {
        $values = $request->validate([
            'team'=>'required|string|max:190','leader_id'=>'required|integer|min:1','confirm_transfer'=>'sometimes|accepted',
        ]);
        $team = $values['team'];
        $back = '?view=teams&team='.rawurlencode($team).'#responsavel';
        try {
            DB::transaction(function () use ($team,$values): void {
                $sourceTeam = Account::whereKey($values['leader_id'])->value('team');
                $teams = array_values(array_unique(array_filter([$team,$sourceTeam],fn($value)=>$value!==null)));
                $roster = DB::table('people')->whereIn('team',$teams)->where('active',true)
                    ->orderBy('id')->lockForUpdate()->get(['id','team']);
                if ($team==='Sem líder cadastrado' || !$roster->containsStrict('team',$team)) {
                    throw new DomainException('Selecione uma equipe ativa com responsável cadastrado no headcount.');
                }

                $leaders = Account::where('active',true)->where('role','<>','analyst')
                    ->where(fn($query)=>$query->where('team',$team)->orWhere('id',$values['leader_id']))
                    ->orderBy('id')->lockForUpdate()->get();
                $leader = $leaders->find($values['leader_id']);
                if (!$leader || $leader->team===$team) {
                    throw new DomainException('Selecione outro usuário ativo.');
                }
                if ($leader->team!==$sourceTeam) {
                    throw new DomainException('O vínculo do líder mudou. Confira a equipe de origem e tente novamente.');
                }
                if ($sourceTeam!==null && empty($values['confirm_transfer'])) {
                    throw new DomainException('Confirme a transferência da equipe de origem antes de salvar.');
                }

                $previousBadge = $this->teamResponsibleBadge($team);
                $assignments = [['name'=>$this->teamLeaderKey($team),'value'=>$leader->badge]];
                if ($sourceTeam!==null) {
                    $assignments[] = ['name'=>$this->teamLeaderKey($sourceTeam),'value'=>'unassigned'];
                }
                DB::table('settings')->upsert($assignments,['name'],['value']);
                Account::where('team',$team)->where('role','<>','analyst')->where('id','<>',$leader->id)
                    ->where(fn($query)=>$query->where('role','leader')->orWhere('badge',$previousBadge))
                    ->update(['team'=>null]);
                $leader->update(['team'=>$team]);
            },3);
        } catch (DomainException $error) {
            return $this->message($error->getMessage(),$back);
        }

        return $this->message('Responsável atualizado para as próximas chamadas.',$back);
    }

    private function reassignPerson(Request $request): RedirectResponse
    {
        $values = $request->validate([
            'person_id'=>'required|integer|min:1',
            'destination_team'=>'required|string|max:190',
        ]);
        $team = $values['destination_team'];
        $back = '?view=teams&edit='.$values['person_id'].'#editar-colaborador';

        try {
            DB::transaction(function () use ($values,$team): void {
                $query = DB::table('people')->where('id',$values['person_id'])->where('active',true);
                $person = $query->lockForUpdate()->first(['team']);
                if (!$person) {
                    throw new DomainException('O colaborador não está ativo na base atual.');
                }
                if ($person->team===$team) {
                    throw new DomainException('Selecione outro responsável para o colaborador.');
                }

                $leader = Account::where('active',true)->where('role','<>','analyst')->where('team',$team)
                    ->orderBy('id')->lockForUpdate()->first(['id']);
                if ($team==='Sem líder cadastrado' || !$leader) {
                    throw new DomainException('Selecione uma equipe com responsável ativo vinculado.');
                }

                $query->update(['team'=>$team]);
            },3);
        } catch (DomainException $error) {
            if (!DB::table('people')->where('id',$values['person_id'])->where('active',true)->exists()) {
                $back = '?view=teams#colaboradores';
            }
            return $this->message($error->getMessage(),$back);
        }

        return $this->message('Colaborador vinculado ao novo responsável.',
            '?view=teams&team='.rawurlencode($team).'#colaboradores');
    }

    private function editPerson(Request $request): RedirectResponse
    {
        if (is_string($request->input('shift'))) {
            $request->merge(['shift'=>headerCell($request->input('shift'))]);
        }
        $values = $request->validate([
            'person_id'=>'required|integer|min:1',
            'shift'=>'required|string|max:16',
            'area'=>'required|string|max:150',
            'job_title'=>'nullable|string|max:150',
        ]);
        $person = DB::transaction(function () use ($values) {
            $query = DB::table('people')->where('id',$values['person_id'])->where('active',true);
            $person = $query->lockForUpdate()->first(['team']);
            if ($person) {
                $query->update([
                    'shift'=>$values['shift'],
                    'area'=>$values['area'],
                    'job_title'=>$values['job_title'] ?? null,
                ]);
            }
            return $person;
        },3);

        if (!$person) {
            return $this->message('O colaborador não está ativo na base atual.','?view=teams#colaboradores');
        }
        return $this->message('Cadastro do colaborador atualizado.','?view=teams&team='.rawurlencode($person->team).'#colaboradores');
    }

    private function teams(Request $request, array $teamLabels, bool $canTransfer, bool $canEditPeople): array
    {
        $active = DB::table('people')->where('people.active',true);
        $summary = (clone $active)
            ->select('people.team','people.shift')
            ->selectRaw('COUNT(*) AS total, SUM(CASE WHEN provider_id IS NOT NULL THEN 1 ELSE 0 END) AS third')
            ->groupBy('people.team','people.shift')->orderBy('people.shift')->orderBy('people.team')->get();
        $availableTeams = $summary->pluck('team')->unique()->sortBy(fn($team)=>teamName($teamLabels,$team));
        $availableShifts = $summary->pluck('shift')->unique();
        $team = $request->query('team','');
        $shift = $request->query('shift','');
        $team = is_string($team) && $availableTeams->containsStrict($team) ? $team : '';
        $shift = is_string($shift) && $availableShifts->containsStrict($shift) ? $shift : '';
        $query = $request->query('q','');
        $query = is_string($query) ? mb_substr(trim($query),0,120) : '';
        $summary = $summary->filter(fn($group)=>($team==='' || $group->team===$team)
            && ($shift==='' || $group->shift===$shift));
        if ($team!=='') $active->where('people.team',$team);
        if ($shift!=='') $active->where('people.shift',$shift);
        $active->leftJoin('providers','providers.id','=','people.provider_id');
        if ($query!=='') {
            $search = '%'.$query.'%';
            $active->where(function ($builder) use ($search): void {
                $builder->whereLike('people.name',$search)->orWhereLike('people.person_badge',$search)
                    ->orWhereLike('people.area',$search)->orWhereLike('people.job_title',$search)
                    ->orWhereLike('providers.name',$search);
            });
        }
        $roster = $active->orderBy('people.shift')->orderBy('people.team')->orderBy('people.name')->orderBy('people.id')
            ->paginate(35,['people.id','people.name','people.person_badge','people.team','people.shift','people.area',
                'people.job_title','providers.name as provider_name'])->withQueryString();
        $callAccounts = Account::where('active',true)->orderBy('name')
            ->get(['id','name','badge','team','role','must_change_password']);
        $leaders = $callAccounts->filter(fn(Account $account)=>$account->role!=='analyst');
        $teamCallAccounts = $canTransfer && $team!=='' ? $callAccounts->whereStrict('team',$team) : collect();
        $teamLeaders = $leaders->toBase()->whereNotNull('team')->groupBy('team');
        $availableLeaders = $canTransfer && $team!=='' ? $leaders->filter(
            fn(Account $leader)=>$leader->team!==$team
        ) : collect();
        $editId = ($canEditPeople || $canTransfer) ? filter_var($request->query('edit'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) : false;
        $editing = $editId ? DB::table('people')->where('active',true)->where('id',$editId)
            ->first(['id','name','person_badge','team','shift','area','job_title']) : null;
        if ($editId) abort_unless($editing,404);
        return compact('summary','availableTeams','availableShifts','team','shift','query','roster','teamLabels',
            'canTransfer','teamLeaders','teamCallAccounts','availableLeaders','canEditPeople','editing');
    }

    public function exportAttendance(Request $request, string $format)
    {
        $context = app(ClientContext::class);
        $report = $this->attendanceReport($request,teamNames(DB::connection()->getPdo()),true);
        $clientName = rosterLabel($context->current()->name);
        if ($format==='pdf') {
            return response()->view('attendance-print',$report + compact('clientName'))
                ->header('Cache-Control','private, no-store');
        }

        $workbook = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $summary = $workbook->getActiveSheet()->setTitle('Totais por status');
        $summary->fromArray([['Cliente'],['De',$report['from']],['Até',$report['to']],['Status','Total']]);
        $summary->setCellValueExplicit('B1',$clientName,\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $row = 5;
        foreach (STATUSES as $code=>$label) {
            $summary->fromArray([$label,(int)$report['counts']->get($code,0)],null,'A'.$row++);
        }
        $summary->getColumnDimension('A')->setWidth(34);
        $summary->getColumnDimension('B')->setWidth(34);
        $summary->getStyle('A4:B4')->getFont()->setBold(true);

        $details = $workbook->createSheet()->setTitle('Registros');
        $details->fromArray(['Dia','Colaborador','Turno','Equipe','Setor','Vínculo','Status']);
        $details->freezePane('A2');
        $details->getStyle('A1:G1')->getFont()->setBold(true);
        foreach (['A'=>14,'B'=>36,'C'=>14,'D'=>36,'E'=>26,'F'=>14,'G'=>26] as $column=>$width) {
            $details->getColumnDimension($column)->setWidth($width);
        }
        $row = 2;
        foreach ($report['records'] as $record) {
            $cells = [
                'A'=>date('d/m/Y',strtotime($record->call_day)),
                'B'=>rosterLabel($record->person_name),
                'C'=>$record->shift,
                'D'=>teamName($report['teamLabels'],$record->team),
                'E'=>rosterLabel($record->area),
                'F'=>$record->employment_kind==='third' ? 'Terceiro' : 'Próprio',
                'G'=>STATUSES[$record->status] ?? $record->status,
            ];
            foreach ($cells as $column=>$value) {
                $details->setCellValueExplicit($column.$row,(string)$value,\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $row++;
        }
        $details->setAutoFilter('A1:G'.($row-1));
        $filename = 'relatorio-chamadas-'.$report['from'].'-'.$report['to'].'.xlsx';

        return response()->streamDownload(function () use ($workbook): void {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($workbook))->save('php://output');
        },$filename,['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control'=>'private, no-store']);
    }

    private function calendarEvent(?string $value): ?array
    {
        $event = json_decode($value ?? '',true);
        if (!is_array($event) || !isset(self::CALENDAR_TYPES[$event['type'] ?? ''])) {
            return null;
        }
        return $event + ['label'=>self::CALENDAR_TYPES[$event['type']]];
    }

    private function calendarPage(Request $request): array
    {
        $year = filter_var($request->query('year'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1900,'max_range'=>9999]]) ?: (int)date('Y');
        $months = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];
        $events = [];
        foreach (DB::table('settings')->where('name','like','calendar:'.$year.'-%')->orderBy('name')->get(['name','value']) as $row) {
            if ($event = $this->calendarEvent($row->value)) {
                $date = substr($row->name,strlen('calendar:'));
                $events[(int)substr($date,5,2)][$date] = $event;
            }
        }
        $edit = $request->query('edit');
        $edit = is_string($edit) && str_starts_with($edit,$year.'-') && validDay($edit) ? $edit : null;
        $editing = $edit ? ($events[(int)substr($edit,5,2)][$edit] ?? null) : null;
        $types = self::CALENDAR_TYPES;
        $defaultDate = $year===(int)date('Y') ? date('Y-m-d') : $year.'-01-01';
        return compact('year','months','events','edit','editing','types','defaultDate');
    }

    private function saveCalendarDay(Request $request, string $action): RedirectResponse
    {
        $remove = $action==='remove-calendar-day';
        $rules = ['date'=>'required|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:9999-12-31'];
        if (!$remove) {
            $rules += ['type'=>['required',\Illuminate\Validation\Rule::in(array_keys(self::CALENDAR_TYPES))],
                'note'=>'nullable|string|max:200'];
        }
        $values = $request->validate($rules);
        $name = 'calendar:'.$values['date'];
        $back = '?view=calendar&year='.substr($values['date'],0,4).'#mes-'.(int)substr($values['date'],5,2);
        if ($remove) {
            DB::table('settings')->where('name',$name)->delete();
            return $this->message('Data removida do calendário.',$back);
        }

        $event = ['type'=>$values['type'],'note'=>$values['note'] ?? ''];
        DB::table('settings')->upsert(['name'=>$name,'value'=>json_encode($event,JSON_THROW_ON_ERROR)],['name'],['value']);
        return $this->message('Data salva no calendário operacional.',$back);
    }

    private function attendanceReport(Request $request, array $teamLabels, bool $export = false): array
    {
        $from = $request->query('from',date('Y-m-d'));
        $dates = \Illuminate\Support\Facades\Validator::make([
            'from'=>$from,'to'=>$request->query('to',$from),
        ],['from'=>'required|date_format:Y-m-d','to'=>'required|date_format:Y-m-d|after_or_equal:from'])->validate();
        ['from'=>$from,'to'=>$to] = $dates;
        $status = $request->query('status','');
        $status = is_string($status) && isset(STATUSES[$status]) ? $status : '';

        $records = DB::table('attendance as punches')
            ->join('closures as calls','calls.id','=','punches.closure_id')
            ->whereBetween('calls.call_day',[$from,$to]);
        $counts = (clone $records)->select('punches.status')->selectRaw('COUNT(*) AS total')
            ->groupBy('punches.status')->pluck('total','status');
        if ($status!=='') {
            $records->where('punches.status',$status);
        }
        $recordCount = (int)($status==='' ? $counts->sum() : $counts->get($status,0));
        $records = $records->select(['calls.id as closure_id','calls.call_day','calls.shift','calls.team',
            'punches.person_id','punches.person_name','punches.area','punches.status','punches.employment_kind'])
            ->orderByDesc('calls.call_day')->orderBy('calls.shift')->orderBy('punches.person_name')
            ->orderBy('calls.id')->orderBy('punches.person_id');
        $records = $export ? $records->lazy(500) : $records->paginate(50)->withQueryString();

        return compact('from','to','status','counts','records','teamLabels','recordCount');
    }

    private function dashboardHeadcount(PDO $db, string $day, string $shift): array
    {
        $closedShift = $shift==='' ? '' : ' AND c.shift=?';
        $rosterShift = $shift==='' ? '' : ' AND p.shift=?';
        $params = [$day,$day,$day];
        if ($shift!=='') array_push($params,$shift,$shift);
        $row = sql($db,"SELECT COUNT(*) AS active,
                COUNT(p.provider_id) AS third,
                SUM(CASE WHEN COALESCE(pl.status,logged.status)='FERIAS' THEN 1 ELSE 0 END) AS vacation,
                SUM(CASE WHEN COALESCE(pl.status,logged.status)='AFASTAMENTO' THEN 1 ELSE 0 END) AS leave_count
            FROM people p
            LEFT JOIN planned_leaves pl ON pl.person_id=p.id AND pl.cancelled_at IS NULL
                AND pl.starts_on<=? AND pl.returns_on>?
            LEFT JOIN (
                SELECT a.person_id,MAX(a.status) AS status FROM attendance a
                JOIN closures c ON c.id=a.closure_id
                WHERE c.call_day=? $closedShift AND a.status IN ('FERIAS','AFASTAMENTO')
                GROUP BY a.person_id
            ) logged ON logged.person_id=p.id
            WHERE p.active=1 $rosterShift",$params)->fetch();
        $result = array_map('intval',$row);
        return $result + ['own'=>$result['active']-$result['third']];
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
        $windowStart = (new \DateTimeImmutable($day))->modify('-19 days')->format('Y-m-d');
        $shiftWhere = $shift === '' ? '' : ' AND c.shift=?';
        $dailyArgs = $shift === '' ? [$day] : [$day,$shift];
        $rangeArgs = $shift === '' ? [$from,$to] : [$from,$to,$shift];
        $headcount = $this->dashboardHeadcount($db,$day,$shift);
        $dailyRows = sql($db,"SELECT c.shift,a.status,a.employment_kind,COUNT(*) AS total FROM attendance a JOIN closures c ON c.id=a.closure_id
            WHERE c.call_day=? GROUP BY c.shift,a.status,a.employment_kind ORDER BY c.shift",[$day])->fetchAll();
        $allCounts = [];
        $byShift = [];
        $byContract = ['own'=>[], 'third'=>[]];
        foreach ($dailyRows as $row) {
            $total = (int)$row['total'];
            $allCounts[$row['status']] = ($allCounts[$row['status']] ?? 0) + $total;
            $byShift[$row['shift']][$row['status']] = ($byShift[$row['shift']][$row['status']] ?? 0) + $total;
            $kind = $row['employment_kind']==='third' ? 'third' : 'own';
            $byContract[$kind][$row['shift']][$row['status']] = $total;
        }
        $counts = $shift==='' ? $allCounts : ($byShift[$shift] ?? []);
        $totals = attendanceTotals($counts);
        $dayTotals = attendanceTotals($allCounts);
        $history = sql($db,"SELECT c.call_day,c.shift,COUNT(DISTINCT c.id) AS teams,
            SUM(a.status='FALTA') AS faltas,SUM(a.status='ATESTADO') AS atestados,
            SUM(a.status IN ('PRESENTE','TREINAMENTO','FALTA','ATESTADO')) AS base
            FROM closures c JOIN attendance a ON a.closure_id=c.id
            WHERE c.call_day BETWEEN ? AND ? $shiftWhere GROUP BY c.call_day,c.shift ORDER BY c.call_day DESC,c.shift",
            $shift==='' ? [$windowStart,$day] : [$windowStart,$day,$shift])->fetchAll();
        $alertLimit = absenceAlertLimit($db);
        $alerts = sql($db,"SELECT p.name,COUNT(DISTINCT c.call_day) AS faltas,MAX(c.call_day) AS latest
            FROM attendance a JOIN closures c ON c.id=a.closure_id JOIN people p ON p.id=a.person_id
            WHERE c.call_day BETWEEN ? AND ? AND a.status='FALTA'
            GROUP BY a.person_id,p.name HAVING COUNT(DISTINCT c.call_day)>=CAST(? AS DECIMAL(10,0))
            ORDER BY faltas DESC,p.name",[$windowStart,$day,$alertLimit])->fetchAll();
        $ranking = sql($db,"SELECT MAX(a.person_name) AS name,SUM(a.status='FALTA') AS faltas,
            SUM(a.status='ATESTADO') AS atestados,COUNT(*) AS total
            FROM attendance a JOIN closures c ON c.id=a.closure_id WHERE c.call_day BETWEEN ? AND ? $shiftWhere
            GROUP BY a.person_id HAVING faltas>0 ORDER BY faltas DESC,name LIMIT 50",$rangeArgs);
        $absent = sql($db,"SELECT a.person_name,a.area,a.status,c.shift,c.team
            FROM attendance a JOIN closures c ON c.id=a.closure_id
            WHERE c.call_day=? $shiftWhere AND a.status IN ('FALTA','ATESTADO') ORDER BY c.shift,a.area,a.person_name",$dailyArgs);
        $allCalls = sql($db,'SELECT * FROM closures WHERE call_day=? ORDER BY shift,team',[$day])->fetchAll();
        $calls = $shift==='' ? $allCalls : array_values(array_filter($allCalls,fn($call)=>$call['shift']===$shift));
        $activeGroups = DB::table('people')->where('active',true)
            ->when($shift!=='',fn($query)=>$query->where('shift',$shift))
            ->select('shift','team','area')->selectRaw('COUNT(*) AS total')
            ->groupBy('shift','team','area')->orderBy('shift')->orderBy('team')->orderBy('area')->get();
        $allExpected = sql($db,'SELECT DISTINCT team,shift FROM people WHERE active=1 ORDER BY shift,team')->fetchAll();
        $expected = $shift==='' ? $allExpected : array_values(array_filter($allExpected,fn($entry)=>$entry['shift']===$shift));
        $closed = [];
        foreach ($allCalls as $call) $closed[$call['team']][$call['shift']] = true;
        $shiftClosures = array_count_values(array_column($allCalls,'shift'));
        $pending = [];
        if ($day===date('Y-m-d')) {
            foreach ($allExpected as $team) {
                if (!isset($closed[$team['team']][$team['shift']])) {
                    $pending[$team['shift']] = ($pending[$team['shift']] ?? 0) + 1;
                }
            }
        }
        $onepageShifts = array_keys($byShift + $shiftClosures + $pending);
        sort($onepageShifts,SORT_NATURAL);
        $breakdown = array_map(function ($item) use ($byShift,$shiftClosures,$dayTotals): array {
            $values = $byShift[$item] ?? [];
            $totals = attendanceTotals($values);
            return [
                'shift'=>(string)$item,
                'present'=>$values['PRESENTE'] ?? 0,
                'faltas'=>$values['FALTA'] ?? 0,
                'atestados'=>$values['ATESTADO'] ?? 0,
                'closed'=>$shiftClosures[$item] ?? 0,
                'impact'=>$dayTotals['base'] && $totals['base'] ? 100*$totals['absent']/$dayTotals['base'] : null,
            ] + $totals;
        },$onepageShifts);
        $contractGroups = [];
        foreach (['own'=>'Próprios','third'=>'Terceiros'] as $kind=>$label) {
            $segmentCounts = [];
            $segmentShifts = [];
            foreach ($byContract[$kind] as $item=>$values) {
                foreach ($values as $status=>$value) $segmentCounts[$status] = ($segmentCounts[$status] ?? 0) + $value;
                $segmentShifts[] = [
                    'shift'=>(string)$item,
                    'faltas'=>$values['FALTA'] ?? 0,
                    'atestados'=>$values['ATESTADO'] ?? 0,
                ] + attendanceTotals($values);
            }
            $contractGroups[] = ['label'=>$label,'breakdown'=>$segmentShifts] + attendanceTotals($segmentCounts);
        }
        $onepage = [
            'day'=>$day,
            'client'=>app(ClientContext::class)->current()->name,
            'present'=>$allCounts['PRESENTE'] ?? 0,
            'faltas'=>$allCounts['FALTA'] ?? 0,
            'atestados'=>$allCounts['ATESTADO'] ?? 0,
            'folgas'=>$allCounts['FOLGA'] ?? 0,
            'closed'=>count($allCalls),
            'pending'=>$day===date('Y-m-d') ? array_sum($pending) : null,
            'breakdown'=>$breakdown,
            'contractGroups'=>$contractGroups,
        ] + $dayTotals;
        $availableShifts = sql($db,'SELECT shift FROM people UNION SELECT shift FROM closures ORDER BY shift')->fetchAll(PDO::FETCH_COLUMN);
        $delivery = ['disabled'=>'Sem destinatários','pending'=>'Pendente','sending'=>'Em envio','sent'=>'Aceito pelo SMTP','failed'=>'Falhou'];
        return compact('day','from','to','shift','counts','history','ranking','absent','calls','expected','closed','availableShifts','delivery','teamLabels','onepage','breakdown','totals','dayTotals','windowStart','alerts','alertLimit','headcount','activeGroups');
    }
}
