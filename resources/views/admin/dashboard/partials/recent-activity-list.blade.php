@forelse ($recentActivity as $activity)
    <div class="list-group-item bg-transparent border-secondary px-3 py-2 d-flex justify-content-between align-items-start gap-3">
        <div class="small">
            <span class="badge badge-soft-muted me-2">{{ $activity->module }}</span>
            <span class="text-white">{{ $activity->description }}</span>
        </div>
        <div class="text-end text-nowrap small text-secondary font-mono-num" style="font-size: 0.75rem;">
            <div>{{ $activity->created_at?->format('d/m H:i') }}</div>
            @if ($activity->user)
                <div style="font-size: 0.7rem;">{{ $activity->user->name }}</div>
            @endif
        </div>
    </div>
@empty
    <div class="p-4 text-center small text-secondary">Sin actividad reciente registrada.</div>
@endforelse
