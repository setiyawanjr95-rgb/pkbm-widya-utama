<x-filament-panels::page>
    <style>
        .rc-note { font-size: .875rem; color: var(--gray-500); }
        .rc-table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .rc-table th { text-align: left; font-weight: 600; padding: .5rem .75rem .5rem 0; border-bottom: 1px solid var(--gray-200); vertical-align: bottom; }
        .rc-table td { padding: .5rem .75rem .5rem 0; border-bottom: 1px solid var(--gray-100); vertical-align: top; }
        .rc-table .c { text-align: center; }
        .rc-sub { display: block; font-weight: 400; font-size: .75rem; color: var(--gray-500); }
        .rc-d { color: var(--danger-600); font-weight: 600; }
        .dark .rc-table th { border-color: rgb(255 255 255 / .1); }
        .dark .rc-table td { border-color: rgb(255 255 255 / .05); }
    </style>
    @php($semester = $this->semester())
    @php($courses = $this->courses())
    @php($rows = $this->rows())

    <x-filament::section>
        {{ $this->form }}
        <p class="rc-note" style="margin-top:.75rem">
            {{ $semester->label() }}: nilai yang masuk {{ $semester->start()->translatedFormat('d F Y') }} s/d {{ $semester->end()->translatedFormat('d F Y') }}.
            Nilai akhir = rata-rata Tugas, Kuis, dan Ujian sesuai bobot tiap mapel (atur di menu Mapel). Kategori yang belum ada nilainya tidak dihitung.
            Predikat: A &ge; 90, B &ge; 80, C &ge; KKM, D di bawah KKM.
        </p>
    </x-filament::section>

    <x-filament::section>
        @if ($courses->isEmpty())
            <p class="rc-note">Belum ada mata pelajaran untuk kelas ini.</p>
        @elseif ($rows->isEmpty())
            <p class="rc-note">Belum ada warga belajar aktif di kelas ini.</p>
        @else
            <div style="overflow-x:auto">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Nama</th>
                            @foreach ($courses as $c)
                                <th class="c">{{ $c->name }}<span class="rc-sub">{{ $c->weight_tugas }}/{{ $c->weight_kuis }}/{{ $c->weight_ujian }} · KKM {{ $c->kkm }}</span></th>
                            @endforeach
                            <th class="c">Rata-rata</th>
                            <th>Rapor</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td style="font-weight:500">
                                    {{ $row['student']->user->name }}
                                    <span class="rc-sub">NISN {{ $row['student']->nisn }}</span>
                                </td>
                                @foreach ($courses as $c)
                                    @php($s = $row['scores'][$c->id])
                                    <td class="c" title="Tugas {{ $s['tugas'] ?? '-' }} · Kuis {{ $s['kuis'] ?? '-' }} · Ujian {{ $s['ujian'] ?? '-' }}">
                                        @if ($s['final'] === null)
                                            -
                                        @else
                                            <span class="{{ $s['predicate'] === 'D' ? 'rc-d' : '' }}">{{ $s['final'] }}</span>
                                            <span class="rc-sub">{{ $s['predicate'] }}</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="c" style="font-weight:600">{{ $row['average'] ?? '-' }}</td>
                                <td style="white-space:nowrap">
                                    <x-filament::link :href="$this->printUrl($row['student'])" target="_blank" icon="heroicon-o-printer" size="sm">Cetak</x-filament::link>
                                    &nbsp;{{ ($this->noteAction)(['student' => $row['student']->id]) }}
                                    @if ($row['note'])
                                        <span class="rc-sub" title="{{ $row['note'] }}">{{ \Illuminate\Support\Str::limit($row['note'], 40) }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="rc-note" style="margin-top:.75rem">Arahkan kursor ke nilai untuk melihat rata-rata Tugas, Kuis, dan Ujian.</p>
        @endif
    </x-filament::section>

    <x-filament-actions::modals />
</x-filament-panels::page>
