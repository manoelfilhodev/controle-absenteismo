@if (empty($printing))
<form class="panel filters dashboard-filters" method="get" action="{{ route('home') }}">
    <input type="hidden" name="view" value="report">
    <label>De<input type="date" name="from" value="{{ $from }}" required></label>
    <label>Até<input type="date" name="to" value="{{ $to }}" required></label>
    <label>Status na lista
        <select name="status">
            <option value="">Todos</option>
            @foreach (STATUSES as $code=>$label)
            <option value="{{ $code }}" @selected($status===$code)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <button><x-icon name="search" />Filtrar</button>
</form>
<div class="actions">
    <a class="button" href="{{ route('attendance.export',['format'=>'excel','from'=>$from,'to'=>$to,'status'=>$status]) }}"><x-icon name="download" />Exportar Excel</a>
    <a class="button quiet" href="{{ route('attendance.export',['format'=>'pdf','from'=>$from,'to'=>$to,'status'=>$status]) }}"><x-icon name="download" />Imprimir / salvar PDF</a>
</div>
@endif

<section class="panel">
    <div class="panel-head">
        <div><h2>Totais por status</h2><p>{{ number_format($counts->sum(),0,',','.') }} registros nas chamadas fechadas do período.</p></div>
    </div>
    <dl class="overview-stats">
        @foreach (STATUSES as $code=>$label)
        <div><dt>{{ $label }}</dt><dd>{{ number_format($counts->get($code,0),0,',','.') }}</dd></div>
        @endforeach
    </dl>
</section>

<section class="panel">
    <div class="panel-head"><div><h2>Registros de chamada</h2><p>{{ number_format($recordCount,0,',','.') }} no filtro selecionado.</p></div></div>
    <div class="table"><table>
        <thead><tr><th>Dia</th><th>Colaborador</th><th>Turno</th><th>Equipe</th><th>Setor</th><th>Vínculo</th><th>Status</th>@if ($canCorrect)<th>Ação</th>@endif</tr></thead>
        <tbody>
        @forelse ($records as $record)
        <tr>
            <td>{{ date('d/m/Y',strtotime($record->call_day)) }}</td>
            <td>{{ rosterLabel($record->person_name) }}</td>
            <td>{{ $record->shift }}</td>
            <td>{{ teamName($teamLabels,$record->team) }}</td>
            <td>{{ rosterLabel($record->area) }}</td>
            <td>{{ $record->employment_kind==='third' ? 'Terceiro' : 'Próprio' }}</td>
            <td><span class="status-tag">{{ STATUSES[$record->status] ?? $record->status }}</span></td>
            @if ($canCorrect)
            <td><a href="{{ route('home',['view'=>'record','id'=>$record->closure_id,'person'=>$record->person_id]) }}#registro-{{ $record->person_id }}" aria-label="Corrigir status de {{ rosterLabel($record->person_name) }}">Corrigir status</a></td>
            @endif
        </tr>
        @empty
        <tr><td colspan="{{ $canCorrect ? 8 : 7 }}">Nenhum registro de chamada para este filtro.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if (empty($printing) && $records->hasPages())
    <div class="actions">
        @if ($records->previousPageUrl())<a class="button quiet" href="{{ $records->previousPageUrl() }}">Anterior</a>@endif
        @if ($records->nextPageUrl())<a class="button quiet" href="{{ $records->nextPageUrl() }}">Próxima</a>@endif
    </div>
    @endif
</section>
