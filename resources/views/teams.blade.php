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
<td>{{ $teamLeaders->get($group->team, collect())->pluck('name')->map(fn($name)=>rosterLabel($name))->implode(', ') ?: 'Sem responsável vinculado' }}</td>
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
<section id="responsavel" class="panel team-transfer">
<div class="panel-head">
    <div><h2>Responsável pela chamada</h2><p>Equipe no headcount · {{ teamName($teamLabels,$team) }}</p></div>
    @if ($canEditPeople)
    <a class="button quiet" href="{{ route('home',['view'=>'settings','section'=>'access','team'=>$team]) }}">Cadastrar acesso</a>
    @endif
</div>

<div class="team-transfer-current">
    <h3>Acessos vinculados à chamada</h3>
    @forelse ($teamCallAccounts as $member)
    <div class="team-transfer-member">
        <strong>{{ rosterLabel($member->name) }}</strong>
        <small>{{ \App\Models\Account::ROLES[$member->role] }} · {{ $member->badge }} · {{ $member->must_change_password ? 'Primeiro acesso pendente' : 'Pode lançar' }}</small>
    </div>
    @empty
    <p>Cadastre um acesso com o crachá do responsável ou selecione um usuário ativo abaixo.</p>
    @endforelse
</div>

@if ($availableLeaders->isNotEmpty())
<form method="post" action="{{ route('actions') }}" class="team-transfer-form" id="team-transfer-form">
    @csrf
    <input type="hidden" name="action" value="transfer-team">
    <input type="hidden" name="team" value="{{ $team }}">
    <label>Novo responsável
        <select name="leader_id" required>
            <option value="">Selecione outro usuário</option>
            @foreach ($availableLeaders as $leader)
            <option value="{{ $leader->id }}" data-origin="{{ $leader->team===null ? '' : teamName($teamLabels,$leader->team) }}">{{ rosterLabel($leader->name) }} · {{ \App\Models\Account::ROLES[$leader->role] }} · {{ $leader->team===null ? 'Sem equipe' : teamName($teamLabels,$leader->team) }}</option>
            @endforeach
        </select>
    </label>
    <p>O novo responsável ganha acesso à chamada desta equipe em todos os turnos. Ele substitui o responsável anterior, e os analistas continuam vinculados.</p>
    <div class="team-transfer-warning" data-transfer-warning>
        <p data-transfer-origin>Se o usuário já tiver equipe, ela poderá ficar sem responsável após a transferência.</p>
        <label class="toggle"><input type="checkbox" name="confirm_transfer" value="1"> Confirmo a saída do usuário da equipe de origem</label>
    </div>
    <div class="actions"><button>Confirmar troca</button></div>
</form>
@endif
</section>
@endif

@if ($editing)
<section id="editar-colaborador" class="panel">
<div class="panel-head"><div><h2>Editar colaborador</h2><p>{{ rosterLabel($editing->name) }} · {{ $editing->person_badge }}</p></div>
<a class="button quiet" href="{{ request()->fullUrlWithoutQuery('edit') }}#colaboradores">Voltar à lista</a></div>
@if ($canEditPeople)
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
</div>
</form>
@endif
@if ($canTransfer)
<section class="team-transfer-form" aria-labelledby="reassign-person-title">
<h3 id="reassign-person-title">Vincular a outro responsável</h3>
@php
    $destinations = $teamLeaders->except([$editing->team,'Sem líder cadastrado']);
    $currentLeaders = $teamLeaders->get($editing->team,collect())->pluck('name')->map(fn($name)=>rosterLabel($name))->implode(', ');
@endphp
<p>Responsável atual · {{ $currentLeaders ?: 'Sem responsável vinculado' }}</p>
@if ($destinations->isEmpty())
<p>Sem outra equipe com responsável ativo disponível.</p>
@else
<form method="post" action="{{ route('actions') }}">
@csrf
<input type="hidden" name="action" value="reassign-person">
<input type="hidden" name="person_id" value="{{ $editing->id }}">
<label>Novo responsável
<select name="destination_team" required>
<option value="">Selecione uma equipe</option>
@foreach ($destinations as $destination => $members)
<option value="{{ $destination }}">{{ $members->pluck('name')->map(fn($name)=>rosterLabel($name))->implode(', ') }} · {{ teamName($teamLabels,$destination) }}</option>
@endforeach
</select>
</label>
<p>Somente este colaborador passa a aparecer na chamada da equipe escolhida.</p>
<div class="actions"><button>Salvar vínculo</button></div>
</form>
@endif
</section>
@endif
</section>
@endif

<section id="colaboradores" class="panel">
<div class="panel-head"><div><h2>Colaboradores</h2><p>{{ $roster->total() }} no filtro selecionado.</p></div></div>
<div class="table"><table><thead><tr><th>Nome</th><th>Chapa</th><th>Equipe</th><th>Turno</th><th>Cargo</th><th>Setor</th><th>Vínculo</th>@if ($canEditPeople || $canTransfer)<th>Ação</th>@endif</tr></thead><tbody>
@forelse ($roster as $person)
<tr><td><strong>{{ rosterLabel($person->name) }}</strong></td><td>{{ $person->person_badge ?? '—' }}</td><td>{{ teamName($teamLabels,$person->team) }}</td>
<td>{{ $person->shift }}</td><td>{{ rosterLabel($person->job_title) ?: '—' }}</td><td>{{ rosterLabel($person->area) }}</td><td>{{ rosterLabel($person->provider_name) ?: 'Próprio' }}</td>
@if ($canEditPeople || $canTransfer)
<td><a href="{{ request()->fullUrlWithQuery(['edit'=>$person->id]) }}#editar-colaborador" aria-label="Editar {{ rosterLabel($person->name) }}">Editar</a></td>
@endif
</tr>
@empty<tr><td colspan="{{ ($canEditPeople || $canTransfer) ? 8 : 7 }}">Nenhum colaborador encontrado.</td></tr>@endforelse
</tbody></table></div>
@if ($roster->hasPages())
<div class="actions">
@if ($roster->previousPageUrl())<a class="button quiet" href="{{ $roster->previousPageUrl() }}#colaboradores">Anterior</a>@endif
@if ($roster->nextPageUrl())<a class="button quiet" href="{{ $roster->nextPageUrl() }}#colaboradores">Próxima</a>@endif
</div>
@endif
</section>
