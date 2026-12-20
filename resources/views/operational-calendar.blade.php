<form class="panel filters" method="get" action="{{ route('home') }}">
    <input type="hidden" name="view" value="calendar">
    <label>Ano<input type="number" name="year" min="1900" max="9999" value="{{ $year }}" required></label>
    <button>Ver ano</button>
</form>

@if ($canHeadcount)
<section class="panel" id="editar-dia">
    <div class="panel-head"><div><h2>{{ $editing ? 'Editar dia' : 'Cadastrar dia' }}</h2><p>O calendário informa o planejamento da operação. O fechamento da chamada continua manual.</p></div></div>
    <form class="filters" method="post" action="{{ route('actions') }}">
        @csrf
        <input type="hidden" name="action" value="save-calendar-day">
        <label>Data<input type="date" name="date" value="{{ old('date',$edit ?? $defaultDate) }}" min="1900-01-01" max="9999-12-31" @readonly($editing) required></label>
        <label>Tipo<select name="type" required>
            @foreach ($types as $type=>$label)
            <option value="{{ $type }}" @selected(old('type',$editing['type'] ?? 'normal')===$type)>{{ $label }}</option>
            @endforeach
        </select></label>
        <label>Observação<input name="note" maxlength="200" value="{{ old('note',$editing['note'] ?? '') }}"></label>
        <button>Salvar dia</button>
    </form>
    @if ($editing)
    <div class="actions">
        <form method="post" action="{{ route('actions') }}">
            @csrf
            <input type="hidden" name="action" value="remove-calendar-day">
            <input type="hidden" name="date" value="{{ $edit }}">
            <button class="quiet">Remover data</button>
        </form>
        <a class="button quiet" href="{{ route('home',['view'=>'calendar','year'=>$year]) }}#editar-dia">Voltar ao cadastro</a>
    </div>
    @endif
</section>
@endif

<div class="calendar-months">
@foreach ($months as $index=>$month)
    <section class="panel" id="mes-{{ $index+1 }}">
        <h2>{{ $month }}</h2>
        @forelse ($events[$index+1] ?? [] as $date=>$event)
        <div class="calendar-day">
            <strong>{{ date('d/m',strtotime($date)) }}</strong>
            <div><strong>{{ $event['label'] }}</strong>@if ($event['note'])<p>{{ $event['note'] }}</p>@endif</div>
            @if ($canHeadcount)
            <a href="{{ route('home',['view'=>'calendar','year'=>$year,'edit'=>$date]) }}#editar-dia" aria-label="Editar {{ date('d/m/Y',strtotime($date)) }}">Editar</a>
            @endif
        </div>
        @empty
        <p>Nenhuma data cadastrada.</p>
        @endforelse
    </section>
@endforeach
</div>
