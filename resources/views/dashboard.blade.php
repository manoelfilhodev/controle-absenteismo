<?php
$historyRows = $history->fetchAll();
$dailySeries = [];
foreach ($historyRows as $item) {
    $date = $item['call_day'];
    $dailySeries[$date] ??= ['faltas'=>0,'atestados'=>0];
    $dailySeries[$date]['faltas'] += (int)$item['faltas'];
    $dailySeries[$date]['atestados'] += (int)$item['atestados'];
}
$dailySeries = array_reverse(array_slice($dailySeries,0,7,true),true);
$chartMax = max([1,...array_values(array_map('array_sum',$dailySeries))]);
?>
<form class="panel filters dashboard-filters" method="get">
<input type="hidden" name="view" value="dashboard">
<label>Dia<input type="date" name="day" value="<?= e($day) ?>"></label>
<label>Turno<select name="shift"><option value="">Todos</option><?php foreach ($availableShifts as $item): ?><option <?= $item===$shift?'selected':'' ?>><?= e($item) ?></option><?php endforeach ?></select></label>
<label>Histórico de<input type="date" name="from" value="<?= e($from) ?>"></label>
<label>Até<input type="date" name="to" value="<?= e($to) ?>"></label>
<button>Filtrar</button></form>
<section class="onepage-toolbar" aria-label="Compartilhamento">
<button type="button" id="generate-onepage" hidden><x-icon name="download" /> Gerar onepage</button>
</section>
<dialog id="onepage-dialog" aria-labelledby="onepage-title">
<div class="panel-head"><h2 id="onepage-title">Onepage do dia</h2><button type="button" class="quiet" id="close-onepage">Fechar</button></div>
<p id="onepage-message" role="status">Gerando imagem…</p>
<img id="onepage-preview" alt="Resumo diário de absenteísmo" hidden>
<div class="actions"><button type="button" id="share-onepage" hidden>Compartilhar</button><a class="button quiet" id="download-onepage" hidden><x-icon name="download" /> Baixar PNG</a></div>
</dialog>
<template id="onepage-data">{{ json_encode($onepage, JSON_THROW_ON_ERROR) }}</template>
<script src="{{ asset('onepage.js').'?v=1' }}" defer></script>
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
<div class="panel-head"><div><h2>Ausências por dia</h2><p>Até 7 dias com chamada fechada, dentro do período selecionado.</p></div>
<div class="chart-legend"><span>Faltas</span><span>Atestados</span></div></div>
@if ($dailySeries)
<div class="trend-list">
@foreach ($dailySeries as $date=>$series)
<div class="trend-row">
<time datetime="{{ $date }}">{{ date('d/m',strtotime($date)) }}</time>
<div class="track" aria-label="{{ $series['faltas'] }} faltas e {{ $series['atestados'] }} atestados">
<span style="width:{{ $series['faltas']*100/$chartMax }}%"></span><span style="width:{{ $series['atestados']*100/$chartMax }}%"></span>
</div>
<strong>{{ array_sum($series) }}</strong>
</div>
@endforeach
</div>
@else
<p class="empty-state">O gráfico aparece após o primeiro fechamento no período.</p>
@endif
</section>
<section class="panel"><h2>Ausências do dia</h2>
<div class="table"><table><thead><tr><th>Colaborador</th><th>Setor</th><th>Turno</th><th>Equipe</th><th>Ocorrência</th></tr></thead><tbody>
<?php foreach ($absent as $row): ?><tr><td><?= e($row['person_name']) ?></td><td><?= e($row['area']) ?></td><td><?= e($row['shift']) ?></td><td><?= e(teamName($teamLabels,$row['team'])) ?></td><td><span class="status-tag <?= $row['status']==='FALTA' ? 'status-absence' : '' ?>"><?= e(STATUSES[$row['status']]) ?></span></td></tr><?php endforeach ?>
<?php if (!($counts['FALTA']??0) && !($counts['ATESTADO']??0)): ?><tr><td colspan="5">Sem ausências registradas nas chamadas fechadas.</td></tr><?php endif ?>
</tbody></table></div></section>
<div class="grid">
<section class="panel"><h2>Histórico por dia e turno</h2><div class="table"><table><thead><tr><th>Dia</th><th>Turno</th><th>Equipes</th><th>Faltas</th><th>Atestados</th></tr></thead><tbody>
<?php foreach ($historyRows as $row): ?><tr><?php foreach ([date('d/m/Y',strtotime($row['call_day'])),$row['shift'],$row['teams'],$row['faltas'],$row['atestados']] as $value): ?><td><?= e($value) ?></td><?php endforeach ?></tr><?php endforeach ?>
</tbody></table></div></section>
<section class="panel"><h2>Ranking de faltas</h2><div class="table"><table><thead><tr><th>Colaborador</th><th>Faltas</th><th>Atestados</th><th>Chamadas</th></tr></thead><tbody>
<?php foreach ($ranking as $row): ?><tr><?php foreach ($row as $value): ?><td><?= e($value) ?></td><?php endforeach ?></tr><?php endforeach ?>
</tbody></table></div></section>
</div>
<section class="panel"><h2>Fechamentos do dia</h2><div class="table"><table><thead><tr><th>Equipe</th><th>Turno</th><th>Responsável</th><th>Horário</th><th>E-mail</th><th>Chamada</th></tr></thead><tbody>
<?php foreach ($calls as $row): ?><tr><td><?= e(teamName($teamLabels,$row['team'])) ?></td><td><?= e($row['shift']) ?></td><td><?= e($row['author_name']) ?></td><td><?= e(attendanceLocalTime($row['saved_at'])) ?></td><td>
<?= e($delivery[$row['delivery']]) ?>
<?php if ($admin && in_array($row['delivery'],['failed','pending'],true)): ?><form method="post" action="{{ route('actions') }}">@csrf
<input type="hidden" name="action" value="retry"><input type="hidden" name="id" value="<?= e($row['id']) ?>"><button class="quiet">Tentar envio</button></form><?php endif ?>
</td><td><a href="?view=record&amp;id=<?= e($row['id']) ?>"><?= $canCorrect ? 'Ver ou corrigir' : 'Ver chamada' ?></a></td></tr><?php endforeach ?>
<?php if ($day===date('Y-m-d')) foreach ($expected as $team): if (isset($closed[$team['team']][$team['shift']])) continue; ?>
<tr><td><?= e(teamName($teamLabels,$team['team'])) ?></td><td><?= e($team['shift']) ?></td><td colspan="4">Sem fechamento</td></tr><?php endforeach ?>
</tbody></table></div></section>
