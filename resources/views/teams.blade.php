<form class="panel filters dashboard-filters" method="get">
<input type="hidden" name="view" value="teams">
<label>Turno<select name="shift"><option value="">Todos</option>
@foreach ($availableShifts as $option)<option value="{{ $option }}" @selected($shift===$option)>{{ $option }}</option>@endforeach
</select></label>
<label>Equipe<select name="team"><option value="">Todas</option>
@foreach ($availableTeams as $option)<option value="{{ $option }}" @selected($team===$option)>{{ teamName($teamLabels,$option) }}</option>@endforeach
</select></label>
<label>Buscar<input type="search" name="q" value="{{ $query }}" maxlength="120" placeholder="Nome, chapa, cargo ou setor"></label>
<button><x-icon name="search" />Filtrar</button>
</form>

<section class="panel">
<div class="panel-head"><div><h2>Equipes ativas</h2><p>Efetivo cadastrado por turno e responsável.</p></div></div>
<div class="table"><table><thead><tr><th>Equipe</th><th>Responsável atual</th><th>Turno</th><th>Próprios</th><th>Terceiros</th><th>Total</th>@if ($canTransfer)<th>Ação</th>@endif</tr></thead><tbody>
@forelse ($summary as $group)
<tr><td><a href="{{ route('home',['view'=>'teams','team'=>$group->team,'shift'=>$group->shift]) }}#colaboradores">{{ teamName($teamLabels,$group->team) }}</a></td>
<td>{{ $teamLeaders->get($group->team, collect())->pluck('name')->map(fn($name)=>rosterLabel($name))->implode(', ') ?: 'Sem líder vinculado' }}</td>
<td>{{ $group->shift }}</td><td>{{ $group->total - $group->third }}</td><td>{{ $group->third }}</td><td><strong>{{ $group->total }}</strong></td>
@if ($canTransfer)
<td>@if ($group->team!=='Sem líder cadastrado')
<a href="{{ route('home',['view'=>'teams','team'=>$group->team]) }}#responsavel">Trocar responsável</a>
@endif</td>
@endif
</tr>
@empty<tr><td colspan="{{ $canTransfer ? 7 : 6 }}">Nenhuma equipe ativa neste filtro.</td></tr>@endforelse
</tbody></table></div>
</section>

@if ($canTransfer && $team!=='' && $team!=='Sem líder cadastrado')
<section id="responsavel" class="panel">
<div class="panel-head"><div><h2>Trocar responsável</h2><p>{{ teamName($teamLabels,$team) }}</p></div></div>
@if ($availableLeaders->isEmpty())
<p>Para cadastrar outro líder, acesse <a href="{{ route('home',['view'=>'settings','section'=>'access']) }}">Configuração → Acessos</a>.</p>
@else
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="transfer-team">
<input type="hidden" name="team" value="{{ $team }}">
<label>Novo responsável<select name="leader_id" required>
<option value="">Selecione um líder</option>
@foreach ($availableLeaders as $leader)
<option value="{{ $leader->id }}">{{ rosterLabel($leader->name) }} · {{ $leader->badge }} · {{ $leader->team===null ? 'Sem equipe' : teamName($teamLabels,$leader->team) }}</option>
@endforeach
</select></label>
<p>O líder escolhido assume as próximas chamadas de todos os turnos da equipe. O vínculo dos demais líderes da equipe será removido.</p>
<label><input type="checkbox" name="confirm_transfer" value="1"> Autorizo retirar o líder da equipe indicada na lista. Se ele for o único líder dessa equipe, ela ficará sem líder vinculado.</label>
<div class="actions"><button>Confirmar troca</button></div>
</form>
@endif
</section>
@endif

@if ($editing)
<section id="editar-colaborador" class="panel">
<div class="panel-head"><div><h2>Editar colaborador</h2><p>{{ rosterLabel($editing->name) }} · {{ $editing->person_badge }}</p></div></div>
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="edit-person">
<input type="hidden" name="person_id" value="{{ $editing->id }}">
<label>Turno<input name="shift" list="turnos-cadastrados" maxlength="16" value="{{ old('shift',$editing->shift) }}" required></label>
<datalist id="turnos-cadastrados">
@foreach ($availableShifts as $option)<option value="{{ $option }}">@endforeach
</datalist>
<label>Setor<input name="area" maxlength="150" value="{{ old('area',$editing->area) }}" required></label>
<label>Função<input name="job_title" maxlength="150" value="{{ old('job_title',$editing->job_title) }}"></label>
<div class="actions">
<button>Salvar alterações</button>
<a class="button quiet" href="{{ request()->fullUrlWithoutQuery('edit') }}#colaboradores">Cancelar</a>
</div>
</form>
</section>
@endif

<section id="colaboradores" class="panel">
<div class="panel-head"><div><h2>Colaboradores</h2><p>{{ $roster->total() }} no filtro selecionado.</p></div></div>
<div class="table"><table><thead><tr><th>Nome</th><th>Chapa</th><th>Equipe</th><th>Turno</th><th>Cargo</th><th>Setor</th><th>Vínculo</th>@if ($canEditPeople)<th>Ação</th>@endif</tr></thead><tbody>
@forelse ($roster as $person)
<tr><td><strong>{{ rosterLabel($person->name) }}</strong></td><td>{{ $person->person_badge ?? '—' }}</td><td>{{ teamName($teamLabels,$person->team) }}</td>
<td>{{ $person->shift }}</td><td>{{ rosterLabel($person->job_title) ?: '—' }}</td><td>{{ rosterLabel($person->area) }}</td><td>{{ rosterLabel($person->provider_name) ?: 'Próprio' }}</td>
@if ($canEditPeople)
<td><a href="{{ request()->fullUrlWithQuery(['edit'=>$person->id]) }}#editar-colaborador" aria-label="Editar {{ rosterLabel($person->name) }}">Editar</a></td>
@endif
</tr>
@empty<tr><td colspan="{{ $canEditPeople ? 8 : 7 }}">Nenhum colaborador encontrado.</td></tr>@endforelse
</tbody></table></div>
@if ($roster->hasPages())
<div class="actions">
@if ($roster->previousPageUrl())<a class="button quiet" href="{{ $roster->previousPageUrl() }}#colaboradores">Anterior</a>@endif
@if ($roster->nextPageUrl())<a class="button quiet" href="{{ $roster->nextPageUrl() }}#colaboradores">Próxima</a>@endif
</div>
@endif
</section>
