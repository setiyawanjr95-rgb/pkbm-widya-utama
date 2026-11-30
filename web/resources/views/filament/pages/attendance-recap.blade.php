<x-filament-panels::page>
    <style>
        .ar-note { font-size: .875rem; color: var(--gray-500); }
        .ar-muted { color: var(--gray-500); }
        .ar-table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .ar-table th { text-align: left; font-weight: 600; padding: .5rem .75rem .5rem 0; border-bottom: 1px solid var(--gray-200); }
        .ar-table td { padding: .5rem .75rem .5rem 0; border-bottom: 1px solid var(--gray-100); }
        .ar-table .c { text-align: center; }
        .dark .ar-table th { border-color: rgb(255 255 255 / .1); }
        .dark .ar-table td { border-color: rgb(255 255 255 / .05); }
    </style>
    @php($semester = $this->semester())
    @php($recap = $this->recap())

    <x-filament::section>
        {{ $this->form }}
        <p class="ar-note" style="margin-top:.75rem">
            {{ $semester->label() }}: {{ $semester->start()->translatedFormat('d F Y') }} s/d {{ $semester->end()->translatedFormat('d F Y') }}.
            Pertemuan dihitung kalau sudah ada absen, atau jadwal wajib absen sudah selesai tanpa absen (dihitung alpa).
        </p>
    </x-filament::section>

    @forelse ($recap as $r)
        <x-filament::section :heading="$r['course']->name" :description="$r['course']->paket.' · '.$r['course']->kelas.' · '.$r['meetings'].' pertemuan wajib absen sudah selesai'" collapsible>
            @if ($r['students']->isEmpty())
                <p class="ar-note">Belum ada warga belajar aktif di kelas ini.</p>
            @else
                <div style="overflow-x:auto">
                    <table class="ar-table">
                        <thead>
                            <tr>
                                <th>Nama</th>
                                <th>NISN</th>
                                <th class="c">Pertemuan</th>
                                <th class="c" style="color:var(--success-600)">Hadir</th>
                                <th class="c" style="color:var(--warning-600)">Izin</th>
                                <th class="c" style="color:var(--info-600)">Sakit</th>
                                <th class="c" style="color:var(--danger-600)">Alpa</th>
                                <th class="c">% Hadir</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($r['students'] as $row)
                                <tr>
                                    <td style="font-weight:500">{{ $row['student']->user->name }}</td>
                                    <td class="ar-muted">{{ $row['student']->nisn }}</td>
                                    <td class="c">{{ $row['total'] }}</td>
                                    <td class="c">{{ $row['hadir'] }}</td>
                                    <td class="c">{{ $row['izin'] }}</td>
                                    <td class="c">{{ $row['sakit'] }}</td>
                                    <td class="c">{{ $row['alpa'] }}</td>
                                    <td class="c">
                                        @if ($row['percent'] === null)
                                            -
                                        @else
                                            <x-filament::badge :color="$row['percent'] >= 75 ? 'success' : ($row['percent'] >= 50 ? 'warning' : 'danger')" style="display:inline-flex">
                                                {{ $row['percent'] }}%
                                            </x-filament::badge>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @empty
        <x-filament::section>
            <p class="ar-note">Tidak ada mata pelajaran yang cocok dengan filter.</p>
        </x-filament::section>
    @endforelse
</x-filament-panels::page>
