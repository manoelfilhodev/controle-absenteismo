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
<div class="table"><table><thead><tr><th>Equipe</th><th>Turno</th><th>Próprios</th><th>Terceiros</th><th>Total</th></tr></thead><tbody>
@forelse ($summary as $group)
<tr><td><a href="{{ route('home',['view'=>'teams','team'=>$group->team,'shift'=>$group->shift]) }}#colaboradores">{{ teamName($teamLabels,$group->team) }}</a></td>
<td>{{ $group->shift }}</td><td>{{ $group->total - $group->third }}</td><td>{{ $group->third }}</td><td><strong>{{ $group->total }}</strong></td></tr>
@empty<tr><td colspan="5">Nenhuma equipe ativa neste filtro.</td></tr>@endforelse
</tbody></table></div>
</section>

<section id="colaboradores" class="panel">
<div class="panel-head"><div><h2>Colaboradores</h2><p>{{ $roster->total() }} no filtro selecionado.</p></div></div>
<div class="table"><table><thead><tr><th>Nome</th><th>Chapa</th><th>Equipe</th><th>Turno</th><th>Cargo</th><th>Setor</th><th>Vínculo</th></tr></thead><tbody>
@forelse ($roster as $person)
<tr><td><strong>{{ rosterLabel($person->name) }}</strong></td><td>{{ $person->person_badge ?? '—' }}</td><td>{{ teamName($teamLabels,$person->team) }}</td>
<td>{{ $person->shift }}</td><td>{{ rosterLabel($person->job_title) ?: '—' }}</td><td>{{ rosterLabel($person->area) }}</td><td>{{ rosterLabel($person->provider_name) ?: 'Próprio' }}</td></tr>
@empty<tr><td colspan="7">Nenhum colaborador encontrado.</td></tr>@endforelse
</tbody></table></div>
@if ($roster->hasPages())
<div class="actions">
@if ($roster->previousPageUrl())<a class="button quiet" href="{{ $roster->previousPageUrl() }}#colaboradores">Anterior</a>@endif
@if ($roster->nextPageUrl())<a class="button quiet" href="{{ $roster->nextPageUrl() }}#colaboradores">Próxima</a>@endif
</div>
@endif
</section>
