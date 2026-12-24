@php
    $ownKey = $stageType === 'order' ? 'order_own' : 'approve_own';
    $crossKey = $stageType === 'order' ? 'order_cross' : 'approve_cross';
    $ownList = $approverGroups[$ownKey] ?? collect();
    $crossList = $approverGroups[$crossKey] ?? collect();
    $selectedStr = (string) ($selectedId ?? '');
    $deptCodeLabel = $departmentCode ?: 'Departemen SPL';
@endphp
<option value="">-- Pilih Approval --</option>
@if($ownList->isNotEmpty())
    <optgroup label="Internal Departemen ({{ $deptCodeLabel }})">
        @foreach($ownList as $cand)
            <option value="{{ $cand->id }}" @selected($selectedStr === (string) $cand->id)>
                {{ $cand->name }} ({{ $cand->position ?: $cand->role->label() }})
            </option>
        @endforeach
    </optgroup>
@endif
@if($crossList->isNotEmpty())
    <optgroup label="Approver Lintas Departemen">
        @foreach($crossList as $cand)
            <option value="{{ $cand->id }}" @selected($selectedStr === (string) $cand->id)>
                [{{ $cand->department?->code ?? 'DEPT' }}] {{ $cand->name }} ({{ $cand->position ?: $cand->role->label() }})
            </option>
        @endforeach
    </optgroup>
@endif
@if($ownList->isEmpty() && $crossList->isEmpty())
    @foreach($approverCandidates ?? [] as $cand)
        <option value="{{ $cand->id }}" @selected($selectedStr === (string) $cand->id)>
            {{ $cand->name }} ({{ $cand->position ?: $cand->role->label() }})
        </option>
    @endforeach
@endif
