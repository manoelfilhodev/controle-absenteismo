<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8"><meta name="theme-color" content="#10151d"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Controle de Absenteísmo</title><link rel="stylesheet" href="{{ asset('style.css').'?v=calendario-operacional-1' }}"><script src="{{ asset('call.js').'?v=situacoes-1' }}" defer></script>
</head>
<body class="{{ $user ? 'signed-in' : 'sign-in' }}">
<div class="app-shell">
@if ($user)
<aside class="sidebar">
<a class="brand" href="{{ route('home') }}"><span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span><span>Absenteísmo</span></a>
<nav class="side-nav" aria-label="Navegação principal">
@if ($canView)
<a href="?view=dashboard" @if (in_array($view,['dashboard','record'],true)) aria-current="page" @endif><x-icon name="dashboard" />Painel</a>
@endif
@if ($canCorrect || $canHeadcount)
<a href="?view=teams" @if ($view==='teams') aria-current="page" @endif><x-icon name="users" />Equipes</a>
@endif
@if (($canLaunch && $user['team']) || $canInspectCall)
<a href="?view=call" @if ($view==='call') aria-current="page" @endif><x-icon name="clipboard" />{{ $canInspectCall ? 'Visão da chamada' : 'Chamada' }}</a>
@endif
@if ($canSchedule)
<a href="?view=leave" @if ($view==='leave') aria-current="page" @endif><x-icon name="calendar" />Férias e afastamentos</a>
@endif
@if ($canRegister)
<a href="?view=settings" @if ($view==='settings') aria-current="page" @endif><x-icon name="settings" />{{ $canHeadcount ? 'Configuração' : 'Usuários' }}</a>
@endif
@if ($master)
<a href="?view=clients" @if ($view==='clients') aria-current="page" @endif><x-icon name="users" />Clientes</a>
@endif
<a href="?view=calendar" @if ($view==='calendar') aria-current="page" @endif><x-icon name="calendar" />Calendário operacional</a>
@if ($canView)
<a href="?view=report" @if ($view==='report') aria-current="page" @endif><x-icon name="sheet" />Relatório de chamada</a>
@endif
@if ($master)
<a href="{{ route('home',['view'=>'clients']) }}#zerar-registros"><x-icon name="alert" />Zerar registros</a>
@endif
</nav>
<form class="exit-form" method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="logout"><button class="exit-button"><x-icon name="logout" />Sair</button>
</form>
</aside>
@endif
<main class="workspace {{ $view==='call' && $user ? 'call-workspace' : '' }}">
@if ($user)
<header class="page-head">
<h1>{{ ['dashboard'=>'Painel de absenteísmo','report'=>'Relatório de chamada','calendar'=>'Calendário operacional','settings'=>$canHeadcount ? 'Configuração' : 'Usuários','record'=>'Detalhes da chamada','clients'=>'Clientes','teams'=>'Equipes','leave'=>'Férias e afastamentos'][$view] ?? 'Chamada do turno' }}</h1>
<span class="account">{{ rosterLabel($client->name) }} · {{ rosterLabel($user['name']) }} · {{ $master ? 'Mestre' : (\App\Models\Account::ROLES[$user['role']] ?? '') }}</span>
</header>
@endif
@if ($flash)<p class="message" role="status">{{ $flash }}</p>@endif
@if ($errors->any())<p class="message" role="alert">Confira os campos informados e tente novamente.</p>@endif
<?php if (!$user): ?>
<form method="post" action="{{ route('actions') }}" class="panel login">
<span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span>
<h1>Absenteísmo</h1>
<p>Entre para acessar sua equipe.</p>
@csrf
<input type="hidden" name="action" value="login">
<label>Cliente<select name="client" required>@foreach ($clientOptions as $option)<option value="{{ $option->slug }}" @selected(request()->query('cliente',$client->slug)===$option->slug)>{{ rosterLabel($option->name) }}</option>@endforeach</select></label>
<label>Crachá<input name="badge" inputmode="numeric" autocomplete="username" maxlength="20" required></label>
<label>PIN ou senha<input name="password" type="password" autocomplete="current-password" maxlength="72" required></label>
<button>Entrar</button>
</form>
<?php elseif ($view==='settings' && $canRegister): echo view('settings',compact('admin','canHeadcount','section','teams','accounts','roles','recipients','user','teamLabels','activePeople','alertLimit','thirdPartyPeople','masterBadge','mailSetup','master') + (isset($providers) ? compact('providers','provider','providerPeople') : []))->render();
elseif ($view==='clients' && $master): echo view('clients',compact('clients','client'))->render();
elseif ($view==='leave' && $canSchedule): echo view('leave',$leavePage)->render();
elseif ($view==='teams' && ($canCorrect || $canHeadcount)): echo view('teams',$teamsPage)->render();
elseif ($view==='calendar'): echo view('operational-calendar',$calendarPage)->render();
elseif ($view==='report' && $canView): echo view('attendance-report',$report)->render();
elseif ($view==='dashboard' && $canView): echo view('dashboard',$dashboard)->render();
elseif ($view==='record' && $canView): echo view('record',compact('closure','punches','correctionHistory','canCorrect','teamLabels'))->render(); ?>
<?php else: ?>
<section class="panel call-panel">
<div class="team-head"><div><span class="section-label">Equipe</span><h2><?= e(teamName($teamLabels,$selectedTeam) ?: 'Equipe sem vínculo') ?></h2></div>
<?php if ($people): ?><span class="shift-label">Turno <?= e($shift) ?></span><?php endif ?></div>
<?php if ($people || $callTeams): ?>
<form method="get" class="filters call-filters">
<input type="hidden" name="view" value="call">
@if ($canInspectCall)
<label>Equipe<select name="team">@foreach ($callTeams as $team)<option value="{{ $team }}" @selected($selectedTeam===$team)>{{ teamName($teamLabels,$team) }}</option>@endforeach</select></label>
@endif
<label>Data<select name="day"><?php foreach ($days as $date): ?><option value="<?= e($date) ?>" <?= $date===$day?'selected':'' ?>><?= e(date('d/m/Y',strtotime($date))) ?></option><?php endforeach ?></select></label>
<?php if (count($shifts)>1): ?><label>Turno<select name="shift"><?php foreach ($shifts as $item): ?><option <?= $item===$shift?'selected':'' ?>><?= e($item) ?></option><?php endforeach ?></select></label><?php else: ?><input type="hidden" name="shift" value="<?= e($shift) ?>"><?php endif ?>
<button class="quiet">Aplicar</button></form>
@if ($calendarEvent)
<p class="message">Calendário operacional · <strong>{{ $calendarEvent['label'] }}</strong>@if ($calendarEvent['note']) · {{ $calendarEvent['note'] }}@endif</p>
@endif
<?php if ($closed): ?><p class="message">Fechada por <?= e(rosterLabel($closed['author_name'])) ?> em <?= e(attendanceLocalTime($closed['saved_at'])) ?>.
@if ($canInspectCall)<a href="{{ route('home',['view'=>'record','id'=>$closed['id']]) }}">Ver registros</a>@endif
</p>
<?php elseif (!$canSubmitCall): ?>
<p>Chamada pendente · {{ count($people) }} colaboradores da equipe. Consulte abaixo os períodos registrados pelo RH.</p>
<div class="table"><table><thead><tr><th>Colaborador</th><th>Chapa</th><th>Setor</th><th>Situação</th></tr></thead><tbody>
@foreach ($people as $person)
<tr><td>{{ rosterLabel($person['name']) }}@if ($person['provider_name'])<br><small>{{ rosterLabel($person['provider_name']) }}</small>@endif</td><td>{{ $person['person_badge'] ?: '—' }}</td><td>{{ rosterLabel($person['area']) }}</td><td>{{ STATUSES[$person['planned_status']] ?? 'Aguardando chamada' }}</td></tr>
@endforeach
</tbody></table></div>
<?php else: ?>
<p>Marque só as ocorrências. Os períodos do RH aparecem automaticamente. Quem ficar sem ocorrência será confirmado como presente ao salvar.</p>
<form method="post" action="{{ route('actions') }}" id="call-form">
@csrf
<input type="hidden" name="action" value="save">
<input type="hidden" name="day" value="<?= e($day) ?>"><input type="hidden" name="shift" value="<?= e($shift) ?>"><input type="hidden" name="version" value="<?= e(rosterVersion($people)) ?>">
<div class="call-tools">
<label>Buscar colaborador<span class="input-icon"><x-icon name="search" /><input type="search" id="person-search" placeholder="Nome, chapa, cargo ou setor" autocomplete="off"></span></label>
<label class="toggle" id="exceptions-filter" hidden><input type="checkbox" id="only-exceptions"> Só com ocorrência</label>
</div>
<p class="empty-list" id="empty-roster" hidden>Nenhum colaborador neste filtro.</p>
<ul class="roster"><?php foreach ($people as $person):
$badgeText = $person['person_badge'] ?? '';
$details = array_filter([$badgeText,rosterLabel($person['job_title']),rosterLabel($person['area']),rosterLabel($person['provider_name'])]);
?>
<li @if ($person['planned_status']) data-planned="true" @endif>
@if ($person['planned_status'])
<div class="planned-person"><span class="person"><strong>{{ rosterLabel($person['name']) }}</strong><small>{{ implode(' · ',$details) }}</small></span>
<span class="status-tag planned-tag">{{ STATUSES[$person['planned_status']] }}<small>Retorno {{ date('d/m/Y',strtotime($person['planned_return'])) }}</small></span></div>
@else
<label><span class="person"><strong><?= e(rosterLabel($person['name'])) ?></strong><small><?= e(implode(' · ',$details)) ?></small></span>
<select name="status[<?= e($person['id']) ?>]" aria-label="Ocorrência de <?= e(rosterLabel($person['name'])) ?>"><option value="">Sem ocorrência</option><?php foreach (STATUSES as $value=>$label): if ($value==='PRESENTE') continue; ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach ?></select></label>
@endif
</li>
<?php endforeach ?></ul>
<div class="save"><div id="call-count" aria-live="polite"><strong><?= count(array_filter($people,fn($person)=>!$person['planned_status'])) ?> presenças</strong><small>Inclui os períodos lançados pelo RH</small></div><button type="submit" id="save-call"><x-icon name="save" />Salvar chamada</button></div>
<dialog id="confirm-call" aria-labelledby="confirm-title">
<h2 id="confirm-title">Fechar chamada?</h2><p id="confirm-summary"></p>
<div class="dialog-actions"><button type="button" class="quiet" id="review-call">Revisar</button><button type="button" id="confirm-save">Confirmar</button></div>
</dialog>
</form>
<?php endif; else: ?><p>Nenhum colaborador atribuído a este acesso.</p><?php endif ?>
</section>
<?php endif ?>
</main>
</div>
</body></html>
