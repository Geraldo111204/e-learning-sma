@if (count($periods) > 0)
    <form method="GET" class="mb-4 flex flex-wrap items-center gap-3">
        <label class="text-sm font-semibold">Periode</label>
        <select name="period" class="input !w-auto" onchange="this.form.submit()">
            @foreach ($periods as $key => $text)
                <option value="{{ $key }}" @selected($key === $period)>{{ $text }}</option>
            @endforeach
        </select>
        @unless ($running)
            <span class="badge badge-muted">Arsip, hanya baca</span>
        @endunless
    </form>
@endif
