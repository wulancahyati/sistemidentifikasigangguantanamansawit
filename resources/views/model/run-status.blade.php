@php
    $stage = $status['stage'] ?? '';
    $labels = ['queued' => 'Antre', 'preparing' => 'Menyiapkan data', 'training' => 'Training', 'evaluating' => 'Evaluasi', 'done' => 'Selesai', 'failed' => 'Gagal'];
    $color = ['done' => 'success', 'failed' => 'danger', 'queued' => 'secondary'][$stage] ?? 'info';
@endphp
<span class="badge badge-{{ $color }}">{{ $labels[$stage] ?? 'Status belum tersedia' }}</span>
@if(isset($status['epoch']))
    <small class="text-muted">Epoch {{ $status['epoch'] }}</small>
@endif
