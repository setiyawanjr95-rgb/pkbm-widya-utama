<x-filament-panels::page>
    <style>
        .cp-note { font-size: .875rem; color: var(--gray-500); }
        .cp-table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .cp-table th { text-align: left; font-weight: 600; padding: .5rem .75rem .5rem 0; border-bottom: 1px solid var(--gray-200); }
        .cp-table td { padding: .4rem .75rem .4rem 0; border-bottom: 1px solid var(--gray-100); vertical-align: middle; }
        .dark .cp-table th { border-color: rgb(255 255 255 / .1); }
        .dark .cp-table td { border-color: rgb(255 255 255 / .05); }
    </style>
    @php($pending = $this->pending())
    @php($processed = $this->processed())

    <x-filament::section>
        {{ $this->form }}
        <p class="cp-note" style="margin-top:.75rem">
            Pilih hasil untuk tiap warga belajar lalu tekan <b>Proses kenaikan kelas</b>. Naik = pindah ke kelas berikutnya,
            kelas terakhir (Kelas 6, 9, 12) = lulus dan akunnya dinonaktifkan. Kelas lama tercatat di riwayat,
            jadi rapor tahun ajaran sebelumnya tetap memakai mapel kelas lama.
        </p>
    </x-filament::section>

    <x-filament::section heading="Belum diproses" :description="$pending->count().' warga belajar'">
        @if ($pending->isEmpty())
            <p class="cp-note">Tidak ada warga belajar aktif yang menunggu diproses di kelas & tahun ajaran ini.</p>
        @else
            <div style="overflow-x:auto">
                <table class="cp-table">
                    <thead><tr><th>Nama</th><th>NISN</th><th>Kelas sekarang</th><th style="width:220px">Hasil</th></tr></thead>
                    <tbody>
                        @foreach ($pending as $s)
                            <tr wire:key="p-{{ $s->id }}">
                                <td style="font-weight:500">{{ $s->user->name }}</td>
                                <td>{{ $s->nisn }}</td>
                                <td>{{ $s->paket }} · {{ $s->kelas }}</td>
                                <td>
                                    <x-filament::input.wrapper>
                                        <x-filament::input.select wire:model="decisions.{{ $s->id }}">
                                            <option value="naik">Naik ke {{ $this->nextLabel($s) }}</option>
                                            <option value="tinggal">Tinggal kelas</option>
                                            <option value="lulus">Lulus</option>
                                        </x-filament::input.select>
                                    </x-filament::input.wrapper>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    @if ($processed->isNotEmpty())
        <x-filament::section heading="Sudah diproses" :description="$processed->count().' warga belajar'" collapsible collapsed>
            <table class="cp-table">
                <thead><tr><th>Nama</th><th>Hasil</th><th>Sekarang</th></tr></thead>
                <tbody>
                    @foreach ($processed as $h)
                        <tr>
                            <td>{{ $h->student->user->name }}</td>
                            <td>{{ \App\Models\StudentClassHistory::RESULTS[$h->result] ?? $h->result }}</td>
                            <td>{{ $h->student->active ? $h->student->kelas : 'Nonaktif' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>
    @endif
</x-filament-panels::page>
