<div style="display: flex; flex-direction: column; gap: 0.875rem; font-size: 0.875rem;">
    @forelse ($summary as $role => $changes)
        <div>
            <div style="font-weight: 600; margin-bottom: 0.25rem;">{{ $role }}</div>
            <ul style="display: flex; flex-direction: column; gap: 0.125rem;">
                @foreach ($changes['granted'] as $ability)
                    <li><span style="color: var(--success-600); font-weight: 600;">+ Grant</span> {{ $ability }}</li>
                @endforeach
                @foreach ($changes['removed'] as $ability)
                    <li><span style="color: var(--danger-600); font-weight: 600;">− Remove</span> {{ $ability }}</li>
                @endforeach
            </ul>
        </div>
    @empty
        <p style="color: var(--gray-500);">No changes to save.</p>
    @endforelse
</div>
