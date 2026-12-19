<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Controle de Absenteísmo</title><link rel="stylesheet" href="{{ asset('style.css').'?v=mobile-1' }}"><script src="{{ asset('call.js').'?v=mobile-1' }}" defer></script>
</head>
<body>
<header><div><span>CONTROLE DE ABSENTEÍSMO</span><h1><?= !$user ? 'Chamada do turno' : e(['dashboard'=>'Absenteísmo', 'settings'=>'Configuração'][$view] ?? 'Chamada do turno') ?></h1></div></header>
<main class="<?= $admin && $view!=='call' ? 'wide' : '' ?>">
<?php if ($flash): ?><p class="message" role="status"><?= e($flash) ?></p><?php endif ?>
@if ($errors->any())
<p class="message" role="alert">Confira os campos informados e tente novamente.</p>
@endif
<?php if (!$user): ?>
<form method="post" action="{{ route('actions') }}" class="panel login">
<h2>Acesse sua equipe</h2>
@csrf
<input type="hidden" name="action" value="login">
<label>Crachá<input name="badge" inputmode="numeric" autocomplete="username" maxlength="20" required autofocus></label>
<label>PIN ou senha<input name="password" type="password" autocomplete="current-password" maxlength="72" required></label>
<button>Entrar</button>
</form>
<?php else: ?>
<nav aria-label="Navegação principal">
<?php if ($admin): ?><a href="?view=dashboard" <?= $view==='dashboard' ? 'aria-current="page"' : '' ?>>Painel</a><a href="?view=settings" <?= $view==='settings' ? 'aria-current="page"' : '' ?>>Configuração</a><?php endif ?>
<?php if ($user['team']): ?><a href="?view=call" <?= $view==='call' ? 'aria-current="page"' : '' ?>>Chamada</a><?php endif ?>
<form method="post" action="{{ route('actions') }}">@csrf
<input type="hidden" name="action" value="logout"><button class="quiet">Sair</button></form>
</nav>
<?php if ($view==='settings' && $admin): ?>
<div class="grid">
<form method="post" action="{{ route('actions') }}" enctype="multipart/form-data" class="panel">@csrf
<input type="hidden" name="action" value="import">
<h2>Headcount</h2><label>Base completa em Excel<input name="roster" type="file" accept=".xlsx,.md" required></label>
<p>Envie a base completa de colaboradores ativos. As equipes são montadas pelo crachá do responsável.</p><p><a href="{{ route('headcount.template') }}">Baixar modelo de headcount</a></p><button>Importar headcount</button>
</form>
<form method="post" action="{{ route('actions') }}" class="panel">@csrf
<input type="hidden" name="action" value="bind"><h2>Testar com meu crachá</h2>
<label>Equipe<select name="team" required><option value="">Selecione</option><?php foreach ($teams as $team): ?><option value="<?= e($team) ?>" <?= $user['team']===$team ? 'selected' : '' ?>><?= e(teamName($teamLabels,$team)) ?></option><?php endforeach ?></select></label>
<button>Vincular ao meu acesso</button></form>
<?php if ($user['team']): ?><form method="post" action="{{ route('actions') }}" class="panel">@csrf
<input type="hidden" name="action" value="unbind"><h2>Encerrar acesso de teste</h2><button class="quiet">Desvincular minha equipe</button></form><?php endif ?>
<form method="post" action="{{ route('actions') }}" class="panel">@csrf
<input type="hidden" name="action" value="leader"><h2>Adicionar líder</h2>
<label>Equipe<select name="team" required><option value="">Selecione</option><?php foreach ($teams as $team): ?><option value="<?= e($team) ?>"><?= e(teamName($teamLabels,$team)) ?></option><?php endforeach ?></select></label>
<label>Nome<input name="name" maxlength="190" required></label>
<label>Crachá<input name="badge" inputmode="numeric" maxlength="20" required></label>
<label>PIN individual<input name="pin" inputmode="numeric" type="password" minlength="6" maxlength="12" required></label>
<button>Cadastrar líder</button></form>
<form method="post" action="{{ route('actions') }}" class="panel">@csrf
<input type="hidden" name="action" value="recipients"><h2>Avisos por e-mail</h2>
<label>Destinatários, um por linha<textarea name="recipients" rows="5"><?= e(implode("\n",$recipients)) ?></textarea></label>
<button>Salvar destinatários</button></form>
</div>
<?php if ($leaders): ?><section class="panel"><h2>Líderes com acesso</h2><div class="table"><table><thead><tr><th>Líder</th><th>Crachá</th><th>Equipe</th><th>Acesso</th></tr></thead><tbody>
<?php foreach ($leaders as $leader): ?><tr><td><?= e($leader['name']) ?></td><td><?= e($leader['badge']) ?></td><td><?= e(teamName($teamLabels,$leader['team'])) ?></td><td><form method="post" action="{{ route('actions') }}">@csrf
<input type="hidden" name="action" value="disable"><input name="id" type="hidden" value="<?= e($leader['id']) ?>"><button class="quiet">Desativar acesso</button></form></td></tr><?php endforeach ?>
</tbody></table></div></section><?php endif ?>
<?php elseif ($view==='dashboard' && $admin): echo view('dashboard',$dashboard)->render(); ?>
<?php else: ?>
<section class="panel call-panel">
<div class="team-head"><div><h2><?= e(teamName($teamLabels,$user['team']) ?: 'Equipe sem vínculo') ?></h2><p><?= e($user['name']) ?></p></div>
<?php if ($people): ?><span class="shift-label">Turno <?= e($shift) ?></span><?php endif ?></div>
<?php if ($people): ?>
<form method="get" class="filters call-filters">
<input type="hidden" name="view" value="call">
<label>Data<select name="day"><?php foreach ($days as $date): ?><option value="<?= e($date) ?>" <?= $date===$day?'selected':'' ?>><?= e(date('d/m/Y',strtotime($date))) ?></option><?php endforeach ?></select></label>
<?php if (count($shifts)>1): ?><label>Turno<select name="shift"><?php foreach ($shifts as $item): ?><option <?= $item===$shift?'selected':'' ?>><?= e($item) ?></option><?php endforeach ?></select></label><?php else: ?><input type="hidden" name="shift" value="<?= e($shift) ?>"><?php endif ?>
<button class="quiet">Aplicar</button></form>
<?php if ($closed): ?><p class="message">Fechada por <?= e($closed['author_name']) ?> em <?= e(attendanceLocalTime($closed['saved_at'])) ?>.</p>
<?php else: ?>
<p>Marque só as ocorrências. Quem ficar sem marcação será confirmado como presente ao salvar.</p>
<form method="post" action="{{ route('actions') }}" id="call-form">
@csrf
<input type="hidden" name="action" value="save">
<input type="hidden" name="day" value="<?= e($day) ?>"><input type="hidden" name="shift" value="<?= e($shift) ?>"><input type="hidden" name="version" value="<?= e(rosterVersion($people)) ?>">
<div class="call-tools">
<label>Buscar colaborador<input type="search" id="person-search" placeholder="Nome, chapa, cargo ou setor" autocomplete="off"></label>
<label class="toggle" id="exceptions-filter" hidden><input type="checkbox" id="only-exceptions"> Só com ocorrência</label>
</div>
<p class="empty-list" id="empty-roster" hidden>Nenhum colaborador neste filtro.</p>
<ul class="roster"><?php foreach ($people as $person):
$badgeText = str_starts_with($person['source_key'],'chapa:') ? substr($person['source_key'],6) : '';
$details = array_filter([$badgeText,$person['job_title'],$person['area']]);
?>
<li><label><span class="person"><strong><?= e($person['name']) ?></strong><small><?= e(implode(' · ',$details)) ?></small></span>
<select name="status[<?= e($person['id']) ?>]" aria-label="Ocorrência de <?= e($person['name']) ?>"><option value="">Sem ocorrência</option><?php foreach (STATUSES as $value=>$label): if ($value==='PRESENTE') continue; ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach ?></select></label></li>
<?php endforeach ?></ul>
<div class="save"><div id="call-count" aria-live="polite"><strong><?= count($people) ?> presenças</strong><small>0 ocorrências registradas</small></div><button type="submit" id="save-call">Salvar chamada</button></div>
<dialog id="confirm-call" aria-labelledby="confirm-title">
<h2 id="confirm-title">Fechar chamada?</h2><p id="confirm-summary"></p>
<div class="dialog-actions"><button type="button" class="quiet" id="review-call">Revisar</button><button type="button" id="confirm-save">Confirmar</button></div>
</dialog>
</form>
<?php endif; else: ?><p>Nenhum colaborador atribuído a este acesso.</p><?php endif ?>
</section>
<?php endif; endif ?>
</main></body></html>
