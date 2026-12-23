<x-filament-panels::page>
    <div role="alert" style="padding:.75rem 1rem;border:1px solid #dc2626;border-radius:.5rem">
        Akses break-glass aktif sampai {{ $grant->expires_at?->timezone(config('app.display_timezone', 'Asia/Jakarta'))->format('d M Y H:i') }}.
        Setiap pembukaan halaman ini dicatat. Jangan menyalin isi ke luar sistem.
    </div>

    <x-filament::section heading="Pesan konsultasi">
        @forelse ($messages as $m)
            <div style="margin-bottom:.75rem">
                <strong>{{ $m->sender_role === 'client' ? 'Klien' : 'Profesional' }}</strong>
                <span style="opacity:.7">· {{ $m->created_at->format('d M Y H:i') }}</span>
                <div style="white-space:pre-wrap">{{ $m->body }}</div>
            </div>
        @empty
            <p>Tidak ada pesan.</p>
        @endforelse
    </x-filament::section>

    <x-filament::section heading="Catatan klinis">
        @forelse ($notes as $n)
            <div style="margin-bottom:.75rem">
                <strong>Versi {{ $n->version }}</strong>
                <span style="opacity:.7">· {{ $n->created_at->format('d M Y H:i') }}</span>
                <div style="white-space:pre-wrap">{{ $n->body }}</div>
            </div>
        @empty
            <p>Tidak ada catatan.</p>
        @endforelse
    </x-filament::section>

    <x-filament::section heading="Ringkasan sesi">
        @if ($summary)
            <div style="white-space:pre-wrap">{{ $summary->body }}</div>
            <p style="opacity:.7">{{ $summary->shared_at ? 'Dibagikan ke klien' : 'Belum dibagikan' }}</p>
        @else
            <p>Tidak ada ringkasan.</p>
        @endif
    </x-filament::section>
</x-filament-panels::page>
