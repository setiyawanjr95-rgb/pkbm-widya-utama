<x-filament-panels::page>
    <style>
        .lp-note { font-size: .875rem; color: var(--gray-500); }
        .lp-table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .lp-table th { text-align: center; font-weight: 600; padding: .5rem .4rem; border-bottom: 1px solid var(--gray-200); vertical-align: bottom; font-size: .78rem; max-width: 7rem; }
        .lp-table th.l, .lp-table td.l { text-align: left; }
        .lp-table td { padding: .45rem .4rem; border-bottom: 1px solid var(--gray-100); text-align: center; }
        .lp-sub { display: block; font-weight: 400; font-size: .72rem; color: var(--gray-500); }
        .lp-ok { color: var(--success-600); font-weight: 700; }
        .lp-no { color: var(--gray-300); }
        .lp-bar { height: 6px; border-radius: 3px; background: var(--gray-200); overflow: hidden; min-width: 70px; }
        .lp-bar > div { height: 100%; background: var(--primary-500); }
        .dark .lp-table th { border-color: rgb(255 255 255 / .1); }
        .dark .lp-table td { border-color: rgb(255 255 255 / .05); }
    </style>
    @php($course = $this->course())
    @php($materials = $this->materials())
    @php($rows = $this->rows())

    <x-filament::section>
        {{ $this->form }}
        @if ($course)
            <p class="lp-note" style="margin-top:.75rem">
                {{ $course->paket }} · {{ $course->kelas }} · {{ $materials->count() }} materi.
                {{ $course->sequential ? 'Materi berurutan: materi berikutnya terkunci sampai yang sebelumnya selesai.' : 'Materi bebas dibuka dalam urutan apa saja.' }}
                PDF/video selesai kalau warga belajar menekan "Tandai selesai"; kuis/interaktif selesai kalau nilainya mencapai nilai minimal.
            </p>
        @endif
    </x-filament::section>

    <x-filament::section>
        @if (! $course)
            <p class="lp-note">Belum ada mata pelajaran.</p>
        @elseif ($materials->isEmpty())
            <p class="lp-note">Mapel ini belum punya materi.</p>
        @elseif ($rows->isEmpty())
            <p class="lp-note">Belum ada warga belajar aktif di kelas ini.</p>
        @else
            <div style="overflow-x:auto">
                <table class="lp-table">
                    <thead>
                        <tr>
                            <th class="l">Nama</th>
                            <th class="l">Progres</th>
                            @foreach ($materials as $i => $m)
                                <th title="{{ $m->title }}">{{ $i + 1 }}. {{ \Illuminate\Support\Str::limit($m->title, 18) }}
                                    <span class="lp-sub">{{ \App\Models\LearningMaterial::TYPES[$m->type] ?? $m->type }}{{ $m->min_score ? ' ≥ '.$m->min_score : '' }}</span>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $r)
                            <tr>
                                <td class="l" style="font-weight:500">{{ $r['student']->user->name }}
                                    <span class="lp-sub">{{ $r['last'] ? 'Terakhir '.\Illuminate\Support\Carbon::parse($r['last'])->locale('id')->diffForHumans() : 'Belum ada materi selesai' }}</span>
                                </td>
                                <td class="l" style="min-width:110px">
                                    <div class="lp-bar"><div style="width: {{ $r['percent'] }}%"></div></div>
                                    <span class="lp-sub">{{ $r['count'] }}/{{ $materials->count() }} · {{ $r['percent'] }}%</span>
                                </td>
                                @foreach ($materials as $m)
                                    <td>{!! $r['done']->contains($m->id) ? '<span class="lp-ok">✓</span>' : '<span class="lp-no">–</span>' !!}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
