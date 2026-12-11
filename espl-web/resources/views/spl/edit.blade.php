@extends('layouts.app')

@section('title', "Edit SPL {$splRequest->spl_number} — Sistem e-SPL")

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="m-0" style="font-size: 1.5rem;">Edit / Revisi SPL <span class="font-mono-code">{{ $splRequest->spl_number }}</span></h2>
            <div class="text-muted small">
                Status saat ini: <span class="badge {{ $splRequest->status->badgeClass() }}">{{ $splRequest->status->value }}</span>
            </div>
        </div>
    </div>

    @if($splRequest->status->value === 'REJECTED' && $splRequest->rejection_note)
        <div class="alert alert-danger mb-3">
            <strong><i class="fa-solid fa-comment-dots me-1"></i> Catatan Penolakan Manajer:</strong>
            {{ $splRequest->rejection_note }}
        </div>
    @endif

    @include('spl._form', ['formAction' => route('spl.update', $splRequest), 'splRequest' => $splRequest])
@endsection
