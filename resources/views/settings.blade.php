@if ($canHeadcount)
<nav class="settings-tabs" aria-label="Configuração">
@foreach (['headcount'=>['Headcount','sheet'],'third-party'=>['Terceiros','users'],'access'=>['Acessos','users']] + ($admin ? ['mail'=>['Notificações','mail']] : []) as $key=>[$label,$icon])
<a href="?view=settings&amp;section={{ $key }}" @if ($section===$key) aria-current="page" @endif><x-icon :name="$icon" />{{ $label }}</a>
@endforeach
</nav>
@endif

@if ($section==='headcount')
<div class="settings-layout">
<section class="panel feature-panel">
<div class="panel-head"><div><h2>Importar headcount</h2><p>Envie a lista completa de colaboradores próprios ativos e seus responsáveis.</p></div></div>
<form method="post" action="{{ route('actions') }}" enctype="multipart/form-data">
@csrf
<input type="hidden" name="action" value="import">
<label class="upload-zone"><strong>Planilha de colaboradores</strong><span>Excel .xlsx de até 5 MB</span><input name="roster" type="file" accept=".xlsx,.md" required></label>
<div class="actions"><button><x-icon name="upload" />Importar headcount</button><a class="button quiet" href="{{ route('headcount.template') }}"><x-icon name="download" />Baixar modelo</a></div>
</form>
</section>
<section class="panel roster-overview">
<h2>Base atual</h2>
<dl class="overview-stats"><div><dt>Colaboradores ativos</dt><dd>{{ $activePeople }}</dd></div><div><dt>Próprios</dt><dd>{{ $activePeople-$thirdPartyPeople }}</dd></div><div><dt>Terceiros</dt><dd>{{ $thirdPartyPeople }}</dd></div><div><dt>Equipes com responsável</dt><dd>{{ count($teams) }}</dd></div></dl>
</section>
</div>
@elseif ($section==='third-party')
@include('third-party')
@elseif ($section==='access')
<div class="settings-layout">
<section class="panel feature-panel">
<h2>Cadastrar usuário</h2><p>Escolha o perfil de acesso de acordo com a função.</p>
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="register">
<label>Perfil<select id="account-role" name="role" required>@foreach ($roles as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
<label id="account-team">Equipe de atuação<select name="team"><option value="">Sem equipe (apenas para líder)</option>@foreach ($teams as $team)<option value="{{ $team }}" @selected(request()->query('team')===$team)>{{ teamName($teamLabels,$team) }}</option>@endforeach</select></label>
<label>Nome<input name="name" maxlength="190" required></label>
<label>Crachá<input name="badge" inputmode="numeric" autocomplete="off" maxlength="20" required></label>
<p>A senha inicial será a chapa. O usuário escolherá uma nova senha ao entrar.</p>
<div class="actions"><button>Cadastrar usuário</button></div>
</form>
</section>
@if ($admin)
<section class="panel">
<h2>Chamada de teste</h2>
<p>{{ $user['team'] ? 'Equipe vinculada: '.teamName($teamLabels,$user['team']).'.' : 'Vincule uma equipe ao seu crachá para testar o fluxo.' }}</p>
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="bind">
<label>Equipe<select name="team" required><option value="">Selecione a equipe</option>@foreach ($teams as $team)<option value="{{ $team }}" @selected($user['team']===$team)>{{ teamName($teamLabels,$team) }}</option>@endforeach</select></label>
<div class="actions"><button class="quiet">Vincular equipe</button></div>
</form>
@if ($user['team'])
<form class="actions" method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="unbind"><button class="text-button">Desvincular equipe de teste</button>
</form>
@endif
</section>
@endif
</div>
<section class="panel"><h2>Usuários ativos</h2>
@if ($accounts)
<div class="table"><table><thead><tr><th>Nome</th><th>Crachá</th><th>Perfil</th><th>Equipe</th>@if ($admin)<th>Acesso</th>@endif</tr></thead><tbody>
@foreach ($accounts as $account)
<tr><td>{{ rosterLabel($account['name']) }}</td><td>{{ $account['badge'] }}</td>
<td>{{ \App\Models\Account::ROLES[$account['role']] ?? $account['role'] }} @if ($account['must_change_password'])<small class="section-label">Troca de senha pendente</small>@endif</td><td>{{ teamName($teamLabels,$account['team']) ?: '—' }}</td>
@if ($admin)
<td>
@if ($account['id']!=$user['id'] && $account['badge']!==$masterBadge && ($account['role']!=='admin' || $master))
<details class="password-reset"><summary>Redefinir senha</summary>
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="reset-account-password">
<input type="hidden" name="id" value="{{ $account['id'] }}">
<label>Senha temporária<input name="temporary_password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
<div class="actions"><button>Redefinir senha</button></div>
</form></details>
@endif
@if (in_array($account['role'],\App\Models\Account::CALL_ROLES,true))<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="disable"><input type="hidden" name="id" value="{{ $account['id'] }}"><button class="quiet">Desativar</button></form>@endif</td>
@endif
</tr>
@endforeach
</tbody></table></div>
@else
<p>Nenhum usuário ativo.</p>
@endif
</section>
@else
<section class="panel feature-panel notification-panel">
<h2>Avisos por e-mail</h2><p>Os destinatários recebem um resumo a cada fechamento de chamada.</p>
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="recipients">
<label>Um destinatário por linha<textarea name="recipients" rows="6">{{ implode("\n",$recipients) }}</textarea></label>
<div class="actions"><button>Salvar destinatários</button></div>
</form>
</section>
<section class="panel feature-panel notification-panel">
<h2>Testar envio de e-mail</h2>
@if ($mailSetup)<p>{{ $mailSetup }}</p>@endif
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="test-mail">
<label>E-mail de teste<input name="test_recipient" type="email" maxlength="190" required></label>
<div class="actions"><button><x-icon name="mail" />Enviar teste</button></div>
</form>
</section>
<section id="absence-alert" class="panel feature-panel notification-panel">
<h2>Alerta de faltas</h2><p>O painel sinaliza quem atingir esse número de dias com falta em 20 dias corridos.</p>
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="alert-limit">
<label>Dias com falta para alertar<input type="number" name="absence_alert_limit" min="1" max="20" step="1" value="{{ $alertLimit }}" required></label>
<div class="actions"><button>Salvar limite</button></div>
</form>
</section>
@endif
