@extends('layouts.app')

@section('title', 'Ajukan SPL Baru — Sistem e-SPL')

@section('content')
    <div class="mb-3">
        <h2 class="m-0" style="font-size: 1.5rem;">Ajukan Surat Perintah Lembur (e-SPL)</h2>
        <div class="text-muted small">
            Departemen: <strong>{{ $department?->name ?? 'Pilih Departemen' }}</strong> &bull; Jam rencana dihitung otomatis melalui Rust Engine sebelum disimpan.
        </div>
    </div>

    @include('spl._form', ['formAction' => route('spl.store')])
@endsection
