<nav class="settings-tabs" aria-label="Configuração">
@foreach (['headcount'=>['Headcount','sheet'],'access'=>['Acessos','users'],'mail'=>['Notificações','mail']] as $key=>[$label,$icon])
<a href="?view=settings&amp;section={{ $key }}" @if ($section===$key) aria-current="page" @endif><x-icon :name="$icon" />{{ $label }}</a>
@endforeach
</nav>

@if ($section==='headcount')
<div class="settings-layout">
<section class="panel feature-panel">
<div class="panel-head"><div><h2>Importar headcount</h2><p>Envie a lista completa de colaboradores ativos e seus responsáveis.</p></div></div>
<form method="post" action="{{ route('actions') }}" enctype="multipart/form-data">
@csrf
<input type="hidden" name="action" value="import">
<label class="upload-zone"><strong>Planilha de colaboradores</strong><span>Excel .xlsx de até 5 MB</span><input name="roster" type="file" accept=".xlsx,.md" required></label>
<div class="actions"><button><x-icon name="upload" />Importar headcount</button><a class="button quiet" href="{{ route('headcount.template') }}"><x-icon name="download" />Baixar modelo</a></div>
</form>
</section>
<section class="panel roster-overview">
<h2>Base atual</h2>
<dl class="overview-stats"><div><dt>Colaboradores ativos</dt><dd>{{ $activePeople }}</dd></div><div><dt>Equipes com responsável</dt><dd>{{ count($teams) }}</dd></div></dl>
</section>
</div>
@elseif ($section==='access')
<div class="settings-layout">
<section class="panel feature-panel">
<h2>Adicionar líder</h2><p>Vincule o crachá do responsável à equipe para liberar a chamada.</p>
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="leader">
<label>Equipe<select name="team" required><option value="">Selecione a equipe</option>@foreach ($teams as $team)<option value="{{ $team }}">{{ teamName($teamLabels,$team) }}</option>@endforeach</select></label>
<label>Nome<input name="name" maxlength="190" required></label>
<div class="form-pair">
<label>Crachá<input name="badge" inputmode="numeric" autocomplete="off" maxlength="20" required></label>
<label>PIN individual<input name="pin" inputmode="numeric" autocomplete="new-password" type="password" minlength="6" maxlength="12" required></label>
</div>
<div class="actions"><button>Cadastrar líder</button></div>
</form>
</section>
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
</div>
<section class="panel"><h2>Líderes com acesso</h2>
@if ($leaders)
<div class="table"><table><thead><tr><th>Líder</th><th>Crachá</th><th>Equipe</th><th>Acesso</th></tr></thead><tbody>
@foreach ($leaders as $leader)
<tr><td>{{ $leader['name'] }}</td><td>{{ $leader['badge'] }}</td><td>{{ teamName($teamLabels,$leader['team']) }}</td><td><form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="disable"><input type="hidden" name="id" value="{{ $leader['id'] }}"><button class="quiet">Desativar</button></form></td></tr>
@endforeach
</tbody></table></div>
@else
<p>Nenhum líder cadastrado.</p>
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
@endif
