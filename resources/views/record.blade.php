<section class="panel">
<div class="panel-head">
<div><h2>{{ teamName($teamLabels,$closure['team']) }}</h2>
<p>{{ date('d/m/Y',strtotime($closure['call_day'])) }} · Turno {{ $closure['shift'] }} · Fechada por {{ rosterLabel($closure['author_name']) }} em {{ attendanceLocalTime($closure['saved_at']) }}</p></div>
<a class="button quiet" href="?view=dashboard&amp;day={{ $closure['call_day'] }}&amp;shift={{ rawurlencode($closure['shift']) }}">Voltar ao painel</a>
</div>
<div class="record-list">
@foreach ($punches as $punch)
<article class="roster-record" id="registro-{{ $punch['person_id'] }}">
<div class="record-summary"><div><strong>{{ rosterLabel($punch['person_name']) }}</strong><p>{{ rosterLabel($punch['area']) }}</p></div>
<span class="status-tag {{ $punch['status']==='FALTA' ? 'status-absence' : '' }}">{{ STATUSES[$punch['status']] }}</span></div>
@if ($canCorrect)
<details @if (request()->query('person')===(string)$punch['person_id']) open @endif>
<summary>Corrigir lançamento</summary>
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="correct">
<input type="hidden" name="id" value="{{ $closure['id'] }}">
<input type="hidden" name="person_id" value="{{ $punch['person_id'] }}">
<input type="hidden" name="last_correction" value="{{ $punch['last_correction'] }}">
<label>Situação<select name="status" required>@foreach (STATUSES as $key=>$label)<option value="{{ $key }}" @selected($key===$punch['status'])>{{ $label }}</option>@endforeach</select></label>
<label>Motivo da correção<textarea name="reason" rows="2" maxlength="500" required></textarea></label>
<div class="actions"><button><x-icon name="save" />Salvar correção</button></div>
</form>
</details>
@endif
</article>
@endforeach
</div>
</section>
<section class="panel"><h2>Histórico de correções</h2>
@if ($correctionHistory)
<div class="table"><table><thead><tr><th>Colaborador</th><th>Situação anterior</th><th>Nova situação</th><th>Responsável</th><th>Horário</th><th>Motivo</th></tr></thead><tbody>
@foreach ($correctionHistory as $change)
<tr><td>{{ rosterLabel($change['person_name']) }}</td><td>{{ STATUSES[$change['previous_status']] }}</td><td>{{ STATUSES[$change['new_status']] }}</td><td>{{ rosterLabel($change['author_name']) }}</td><td>{{ attendanceLocalTime($change['corrected_at']) }}</td><td>{{ $change['reason'] }}</td></tr>
@endforeach
</tbody></table></div>
@else
<p>Nenhuma correção registrada.</p>
@endif
</section>
