<div class="brd-card p-3">
    <h5 class="brd-section-title">{{ $heading }}</h5>
    <div class="table-responsive">
        <table class="table table-sm brd-table mb-0">
            <thead><tr><th>Parameter</th><th>Nilai</th></tr></thead>
            <tbody>
            @foreach($result as $key => $value)
                @if(!is_array($value))
                    <tr><td>{{ str_replace('_', ' ', $key) }}</td><td>{{ $value ?? '—' }}</td></tr>
                @endif
            @endforeach
            </tbody>
        </table>
    </div>
</div>
