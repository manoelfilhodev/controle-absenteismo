<section class="panel">
<div class="panel-head">
<div><h2>Registrar período</h2><p>A data de retorno é o primeiro dia fora do afastamento.</p></div>
</div>
<form class="filters leave-search" method="get">
<input type="hidden" name="view" value="leave">
<label>Buscar colaborador<input name="q" type="search" value="{{ $query }}" maxlength="120" placeholder="Nome, chapa ou setor"></label>
<button class="quiet"><x-icon name="search" />Buscar</button>
</form>
@if ($people->isEmpty())
<p>Nenhum colaborador ativo nesta busca.</p>
@else
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="schedule-leave">
<div class="filters">
<label>Colaborador<select name="person_id" required><option value="">Selecione</option>
@foreach ($people as $person)<option value="{{ $person->id }}" @selected((string)old('person_id')===(string)$person->id)>{{ rosterLabel($person->name) }}{{ $person->person_badge ? ' · '.$person->person_badge : '' }} · {{ teamName($teamLabels,$person->team) }}</option>@endforeach
</select></label>
<label>Tipo<select name="leave_status"><option value="FERIAS">Férias</option><option value="AFASTAMENTO" @selected(old('leave_status')==='AFASTAMENTO')>Afastamento</option></select></label>
<label>Início<input type="date" name="starts_on" required value="{{ old('starts_on') }}"></label>
<label>Retorno<input type="date" name="returns_on" required value="{{ old('returns_on') }}"></label>
<button><x-icon name="save" />Salvar período</button>
</div>
@error('returns_on')<p class="message" role="alert">Informe uma data de retorno depois do início.</p>@enderror
</form>
@endif
</section>
<section class="panel">
<h2>Períodos registrados</h2>
<div class="table"><table><thead><tr><th>Colaborador</th><th>Tipo</th><th>Início</th><th>Retorno</th><th>Registrado por</th><th>Situação</th></tr></thead><tbody>
@forelse ($periods as $period)
<tr><td>{{ rosterLabel($period->name) }}{{ $period->person_badge ? ' · '.$period->person_badge : '' }}</td><td>{{ STATUSES[$period->status] }}</td>
<td>{{ date('d/m/Y',strtotime($period->starts_on)) }}</td><td>{{ date('d/m/Y',strtotime($period->returns_on)) }}</td><td>{{ rosterLabel($period->author) }}</td>
<td>@if ($period->cancelled_at) Cancelado
@elseif ($period->returns_on<=date('Y-m-d')) Concluído
@else
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="cancel-leave"><input type="hidden" name="leave_id" value="{{ $period->id }}">
<button class="quiet">Cancelar período</button>
</form>
@endif</td></tr>
@empty<tr><td colspan="6">Nenhum período registrado.</td></tr>@endforelse
</tbody></table></div>
@if ($periods->hasPages())
<div class="actions">
@if ($periods->previousPageUrl())<a class="button quiet" href="{{ $periods->previousPageUrl() }}">Anterior</a>@endif
@if ($periods->nextPageUrl())<a class="button quiet" href="{{ $periods->nextPageUrl() }}">Próxima</a>@endif
</div>
@endif
</section>
