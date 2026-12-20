<?php
$dailySeries = [];
for ($offset=0;$offset<20;$offset++) {
    $date = (new DateTimeImmutable($windowStart))->modify('+'.$offset.' days')->format('Y-m-d');
    $dailySeries[$date] = ['faltas'=>0,'atestados'=>0,'base'=>0];
}
foreach ($history as $item) {
    foreach (['faltas','atestados','base'] as $field) $dailySeries[$item['call_day']][$field] += (int)$item[$field];
}
?>
<form class="panel filters dashboard-filters" method="get">
<input type="hidden" name="view" value="dashboard">
<label>Dia<input type="date" name="day" value="<?= e($day) ?>"></label>
<label>Turno<select name="shift"><option value="">Todos</option><?php foreach ($availableShifts as $item): ?><option <?= $item===$shift?'selected':'' ?>><?= e($item) ?></option><?php endforeach ?></select></label>
<label>Ranking de<input type="date" name="from" value="<?= e($from) ?>"></label>
<label>Até<input type="date" name="to" value="<?= e($to) ?>"></label>
<button>Filtrar</button></form>
<section class="headcount-summary" aria-labelledby="headcount-title">
<div class="panel-head">
<div><h2 id="headcount-title">Quadro de colaboradores</h2><p>{{ $shift==='' ? 'Todos os turnos' : 'Turno '.$shift }} · Férias e afastamentos em {{ date('d/m/Y',strtotime($day)) }}</p></div>
</div>
<div class="kpis headcount-kpis">
@foreach ([
    ['Ativos cadastrados','active','users','metric-focus'],
    ['Próprios','own','users',''],
    ['Terceiros','third','users',''],
    ['Em férias','vacation','calendar',''],
    ['Afastados','leave_count','medical',''],
] as [$label,$key,$icon,$class])
<div class="metric {{ $class }}" data-headcount="{{ $key }}"><span class="metric-label"><x-icon :name="$icon" />{{ $label }}</span><strong>{{ $headcount[$key] }}</strong></div>
@endforeach
</div>
</section>
<section class="onepage-toolbar" aria-label="Compartilhamento">
<button type="button" data-onepage="general" hidden><x-icon name="download" /> Onepage geral</button>
<button type="button" data-onepage="contract" class="quiet" hidden><x-icon name="download" /> Próprios e terceiros</button>
</section>
<dialog id="onepage-dialog" aria-labelledby="onepage-title">
<div class="panel-head"><h2 id="onepage-title">Onepage do dia</h2><button type="button" class="quiet" id="close-onepage">Fechar</button></div>
<p id="onepage-message" role="status">Gerando imagem…</p>
<img id="onepage-preview" alt="Resumo diário de absenteísmo" hidden>
<div class="actions"><button type="button" id="share-onepage" hidden>Compartilhar</button><a class="button quiet" id="download-onepage" hidden><x-icon name="download" /> Baixar PNG</a></div>
</dialog>
<template id="onepage-data">{{ json_encode($onepage, JSON_THROW_ON_ERROR) }}</template>
<script src="{{ asset('onepage.js').'?v=systex-default-1' }}" defer></script>
<section class="panel abs-summary">
<div><span class="section-label">Absenteísmo <?= $shift==='' ? 'geral' : 'do turno '.e($shift) ?></span>
<h2>{{ absenceRate($totals['rate']) }}</h2>
<p>{{ $totals['absent'] }} ausências em {{ $totals['base'] }} pessoas previstas nas chamadas fechadas.</p>
@if ($shift!=='')<p>Percentual geral do dia <strong>{{ absenceRate($dayTotals['rate']) }}</strong></p>@endif</div>
<p>Faltas e atestados entram no cálculo. Folgas, afastamentos e chamadas pendentes ficam fora da base.</p>
</section>
<section class="panel"><h2>Absenteísmo por turno</h2>
<div class="table"><table><thead><tr><th>Turno</th><th>Previstos apurados</th><th>Ausências</th><th>% do turno</th><th>Impacto no dia</th></tr></thead><tbody>
@forelse ($breakdown as $item)
<tr><td>{{ $item['shift'] }}</td><td>{{ $item['base'] }}</td><td>{{ $item['absent'] }}</td><td><strong>{{ absenceRate($item['rate']) }}</strong></td><td>{{ $item['impact']===null ? '—' : number_format($item['impact'],1,',','.').' p.p.' }}</td></tr>
@empty<tr><td colspan="5">Sem chamadas para apurar nesta data.</td></tr>@endforelse
</tbody></table></div>
<p class="section-label">Impacto no dia = ausências do turno ÷ total previsto apurado no dia.</p>
</section>
<section class="panel">
<div class="panel-head"><div><h2>Equipes e setores ativos</h2><p>Quadro cadastrado e situação da chamada no dia selecionado.</p></div></div>
<div class="table"><table><thead><tr><th>Equipe</th><th>Setor</th><th>Turno</th><th>Ativos</th><th>Chamada</th></tr></thead><tbody>
@forelse ($activeGroups as $group)
<tr><td>{{ teamName($teamLabels,$group->team) }}</td><td>{{ rosterLabel($group->area) ?: '—' }}</td>
<td>{{ $group->shift }}</td><td><strong>{{ $group->total }}</strong></td>
<td>{{ isset($closed[$group->team][$group->shift]) ? 'Fechada' : 'Sem fechamento' }}</td></tr>
@empty<tr><td colspan="5">Nenhuma equipe ativa neste filtro.</td></tr>@endforelse
</tbody></table></div>
</section>
<section class="kpis" aria-label="Indicadores do dia">
<?php foreach (['Ausências'=>($counts['FALTA']??0)+($counts['ATESTADO']??0), 'Faltas'=>$counts['FALTA']??0,
    'Atestados'=>$counts['ATESTADO']??0,'Presenças'=>$counts['PRESENTE']??0,'Folgas'=>$counts['FOLGA']??0,
    'Chamadas fechadas'=>count($calls)] as $label=>$value): ?>
<div class="metric <?= $label==='Ausências' ? 'metric-focus' : '' ?>"><span class="metric-label"><x-icon :name="match($label) {
    'Ausências','Faltas'=>'alert','Atestados'=>'medical','Presenças'=>'users','Folgas'=>'calendar',default=>'clipboard',
}" /><?= e($label) ?></span><strong><?= e($value) ?></strong></div>
<?php endforeach ?>
</section>
<section class="panel trend-panel">
<div class="panel-head"><div><h2>Histórico de 20 dias</h2><p>{{ date('d/m/Y',strtotime($windowStart)) }} a {{ date('d/m/Y',strtotime($day)) }}{{ $shift==='' ? '' : ' · Turno '.$shift }}</p></div></div>
<div class="trend-list trend-history">
@foreach ($dailySeries as $date=>$series)
@php($percent = $series['base'] ? 100*($series['faltas']+$series['atestados'])/$series['base'] : null)
<div class="trend-row">
<time datetime="{{ $date }}">{{ date('d/m',strtotime($date)) }}</time>
<div class="track" aria-hidden="true">
@if ($percent!==null)<span style="width:{{ 100*$series['faltas']/$series['base'] }}%"></span><span style="width:{{ 100*$series['atestados']/$series['base'] }}%"></span>@endif
</div>
<span class="trend-base">{{ $series['base'] ? ($series['faltas']+$series['atestados']).'/'.$series['base'] : 'Sem base' }}</span>
<strong>{{ absenceRate($percent) }}</strong>
</div>
@endforeach
</div>
</section>
<section class="panel">
<div class="panel-head"><div><h2><x-icon name="alert" /> Faltas recorrentes</h2><p>Alerta a partir de {{ $alertLimit }} {{ $alertLimit===1 ? 'dia' : 'dias' }} com falta nos últimos 20 dias. Todos os turnos.</p></div>
@if ($admin)<a href="?view=settings&amp;section=mail#absence-alert">Ajustar limite</a>@endif
</div>
<div class="table"><table><thead><tr><th>Colaborador</th><th>Dias com falta</th><th>Última falta</th></tr></thead><tbody>
@forelse ($alerts as $item)
<tr><td>{{ rosterLabel($item['name']) }}</td><td><span class="status-tag status-absence">{{ $item['faltas'] }}</span></td><td>{{ date('d/m/Y',strtotime($item['latest'])) }}</td></tr>
@empty<tr><td colspan="3">Ninguém atingiu o limite nesse período.</td></tr>@endforelse
</tbody></table></div>
</section>
<section class="panel"><h2>Ausências do dia</h2>
<div class="table"><table><thead><tr><th>Colaborador</th><th>Setor</th><th>Turno</th><th>Equipe</th><th>Ocorrência</th></tr></thead><tbody>
<?php foreach ($absent as $row): ?><tr><td><?= e(rosterLabel($row['person_name'])) ?></td><td><?= e(rosterLabel($row['area'])) ?></td><td><?= e($row['shift']) ?></td><td><?= e(teamName($teamLabels,$row['team'])) ?></td><td><span class="status-tag <?= $row['status']==='FALTA' ? 'status-absence' : '' ?>"><?= e(STATUSES[$row['status']]) ?></span></td></tr><?php endforeach ?>
<?php if (!($counts['FALTA']??0) && !($counts['ATESTADO']??0)): ?><tr><td colspan="5">Sem ausências registradas nas chamadas fechadas.</td></tr><?php endif ?>
</tbody></table></div></section>
<div class="grid">
<section class="panel"><h2>Histórico por dia e turno</h2><div class="table"><table><thead><tr><th>Dia</th><th>Turno</th><th>Equipes</th><th>Faltas</th><th>Atestados</th><th>Abs. %</th></tr></thead><tbody>
<?php foreach ($history as $row): ?><tr><?php foreach ([date('d/m/Y',strtotime($row['call_day'])),$row['shift'],$row['teams'],$row['faltas'],$row['atestados'],absenceRate($row['base'] ? 100*($row['faltas']+$row['atestados'])/$row['base'] : null)] as $value): ?><td><?= e($value) ?></td><?php endforeach ?></tr><?php endforeach ?>
</tbody></table></div></section>
<section class="panel"><h2>Ranking de faltas</h2><div class="table"><table><thead><tr><th>Colaborador</th><th>Faltas</th><th>Atestados</th><th>Chamadas</th></tr></thead><tbody>
<?php foreach ($ranking as $row): ?><tr><?php foreach ($row as $key=>$value): ?><td><?= e($key==='name' ? rosterLabel($value) : $value) ?></td><?php endforeach ?></tr><?php endforeach ?>
</tbody></table></div></section>
</div>
<section class="panel"><h2>Fechamentos do dia</h2><div class="table"><table><thead><tr><th>Equipe</th><th>Turno</th><th>Responsável</th><th>Horário</th><th>E-mail</th><th>Chamada</th></tr></thead><tbody>
<?php foreach ($calls as $row): ?><tr><td><?= e(teamName($teamLabels,$row['team'])) ?></td><td><?= e($row['shift']) ?></td><td><?= e(rosterLabel($row['author_name'])) ?></td><td><?= e(attendanceLocalTime($row['saved_at'])) ?></td><td>
<?= e($delivery[$row['delivery']]) ?>
<?php if ($admin && $row['delivery_error']): ?><p class="section-label"><?= e($row['delivery_error']) ?></p><?php endif ?>
<?php if ($admin && in_array($row['delivery'],['disabled','failed','pending'],true)): ?><form method="post" action="{{ route('actions') }}">@csrf
<input type="hidden" name="action" value="retry"><input type="hidden" name="id" value="<?= e($row['id']) ?>"><button class="quiet">Tentar envio</button></form><?php endif ?>
</td><td><a href="?view=record&amp;id=<?= e($row['id']) ?>"><?= $canCorrect ? 'Ver ou corrigir' : 'Ver chamada' ?></a></td></tr><?php endforeach ?>
<?php if ($day===date('Y-m-d')) foreach ($expected as $team): if (isset($closed[$team['team']][$team['shift']])) continue; ?>
<tr><td><?= e(teamName($teamLabels,$team['team'])) ?></td><td><?= e($team['shift']) ?></td><td colspan="4">Sem fechamento</td></tr><?php endforeach ?>
</tbody></table></div></section>
