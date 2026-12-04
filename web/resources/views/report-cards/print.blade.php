<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rapor {{ $semester->label() }}{{ $cards->count() === 1 ? ' - '.$cards->first()['student']->user->name : '' }}</title>
    <style>
        @page { size: A4; margin: 16mm 16mm 18mm; }
        * { box-sizing: border-box; }
        body { font-family: "Times New Roman", Times, serif; color: #000; margin: 0; background: #e5e7eb; font-size: 12pt; }
        .toolbar { position: sticky; top: 0; background: #111827; color: #fff; padding: 10px 16px; display: flex; gap: 12px; align-items: center; font-family: system-ui, sans-serif; font-size: 14px; z-index: 1; }
        .toolbar button { background: #f59e0b; border: 0; color: #111; font-weight: 600; padding: 8px 14px; border-radius: 6px; cursor: pointer; }
        .page { background: #fff; width: 210mm; min-height: 297mm; margin: 16px auto; padding: 16mm; }
        .kop { display: flex; align-items: center; gap: 14px; border-bottom: 3px double #000; padding-bottom: 8px; }
        .kop img { width: 64px; height: 64px; object-fit: contain; }
        .kop h1 { margin: 0; font-size: 18pt; letter-spacing: .5px; }
        .kop p { margin: 2px 0 0; font-size: 10.5pt; }
        h2 { text-align: center; font-size: 13pt; margin: 14px 0 10px; letter-spacing: 1px; }
        .ident { width: 100%; font-size: 11pt; margin-bottom: 10px; }
        .ident td { padding: 2px 4px; vertical-align: top; }
        table.grid { width: 100%; border-collapse: collapse; font-size: 11pt; }
        table.grid th, table.grid td { border: 1px solid #000; padding: 5px 6px; }
        table.grid th { background: #f3f4f6; font-weight: bold; text-align: center; }
        .c { text-align: center; }
        .small { font-size: 9.5pt; color: #333; }
        .row2 { display: flex; gap: 16px; margin-top: 12px; }
        .row2 > div { flex: 1; }
        .note { border: 1px solid #000; min-height: 60px; padding: 6px 8px; font-size: 11pt; }
        .sign { display: flex; justify-content: space-between; margin-top: 28px; font-size: 11pt; }
        .sign div { width: 45%; text-align: center; }
        .sign .space { height: 64px; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .page { margin: 0; padding: 0; width: auto; min-height: auto; page-break-after: always; }
            .page:last-child { page-break-after: auto; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    <span>{{ $cards->count() }} rapor · {{ $semester->label() }}. Di jendela cetak pilih "Simpan sebagai PDF" untuk file PDF.</span>
</div>

@foreach ($cards as $card)
    @php($st = $card['student'])
    <div class="page">
        <div class="kop">
            @if ($logo = media_url($site['logo']))
                <img src="{{ $logo }}" alt="">
            @endif
            <div>
                <h1>{{ $site['site_name'] }}</h1>
                <p>{{ $site['address'] }}</p>
                <p>{{ collect([$site['phone'] ? 'Telp. '.$site['phone'] : null, $site['email'] ?: null])->filter()->implode(' · ') }}</p>
            </div>
        </div>

        <h2>LAPORAN HASIL BELAJAR</h2>

        <table class="ident">
            <tr>
                <td style="width:18%">Nama</td><td style="width:2%">:</td><td style="width:40%"><b>{{ $st->user->name }}</b></td>
                <td style="width:16%">Program</td><td style="width:2%">:</td><td>{{ \App\Models\Student::PAKET[$st->paket] ?? $st->paket }}</td>
            </tr>
            <tr>
                <td>NISN</td><td>:</td><td>{{ $st->nisn }}</td>
                <td>Kelas</td><td>:</td><td>{{ $st->kelas }}</td>
            </tr>
            <tr>
                <td>Tahun ajaran</td><td>:</td><td>{{ $semester->year }}/{{ $semester->year + 1 }}</td>
                <td>Semester</td><td>:</td><td>{{ $semester->term === 1 ? '1 (Ganjil)' : '2 (Genap)' }}</td>
            </tr>
        </table>

        <table class="grid">
            <thead>
                <tr>
                    <th style="width:5%">No</th>
                    <th>Mata Pelajaran</th>
                    <th style="width:9%">KKM</th>
                    <th style="width:9%">Tugas</th>
                    <th style="width:9%">Kuis</th>
                    <th style="width:9%">Ujian</th>
                    <th style="width:11%">Nilai Akhir</th>
                    <th style="width:18%">Predikat</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($card['rows'] as $i => $r)
                    <tr>
                        <td class="c">{{ $i + 1 }}</td>
                        <td>{{ $r['course']->name }}</td>
                        <td class="c">{{ $r['course']->kkm }}</td>
                        <td class="c">{{ $r['tugas'] !== null ? round($r['tugas']) : '-' }}</td>
                        <td class="c">{{ $r['kuis'] !== null ? round($r['kuis']) : '-' }}</td>
                        <td class="c">{{ $r['ujian'] !== null ? round($r['ujian']) : '-' }}</td>
                        <td class="c"><b>{{ $r['final'] ?? '-' }}</b></td>
                        <td class="c">{{ $r['predicate'] ? $r['predicate'].' ('.\App\Support\ReportCard::PREDICATES[$r['predicate']].')' : '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="c">Belum ada mata pelajaran.</td></tr>
                @endforelse
                <tr>
                    <td colspan="6" style="text-align:right"><b>Rata-rata</b></td>
                    <td class="c"><b>{{ $card['average'] ?? '-' }}</b></td>
                    <td></td>
                </tr>
            </tbody>
        </table>
        <p class="small">Nilai akhir = rata-rata Tugas, Kuis, dan Ujian sesuai bobot tiap mata pelajaran. Predikat: A &ge; 90, B &ge; 80, C &ge; KKM, D di bawah KKM.</p>

        <div class="row2">
            <div>
                <table class="grid">
                    <thead><tr><th colspan="2">Ketidakhadiran</th></tr></thead>
                    <tbody>
                        <tr><td>Sakit</td><td class="c" style="width:35%">{{ $card['attendance']['sakit'] }} kali</td></tr>
                        <tr><td>Izin</td><td class="c">{{ $card['attendance']['izin'] }} kali</td></tr>
                        <tr><td>Tanpa keterangan</td><td class="c">{{ $card['attendance']['alpa'] }} kali</td></tr>
                    </tbody>
                </table>
            </div>
            <div>
                <div style="font-weight:bold;margin-bottom:4px">Catatan Tutor</div>
                <div class="note">{{ $card['note'] ?: '-' }}</div>
            </div>
        </div>

        <div class="sign">
            <div>
                <p>Mengetahui,<br>Orang Tua/Wali</p>
                <div class="space"></div>
                <p>( ........................................ )</p>
            </div>
            <div>
                <p>{{ $site['report_place'] ? $site['report_place'].', ' : '' }}{{ now()->translatedFormat('d F Y') }}<br>Kepala {{ $site['site_name'] }}</p>
                <div class="space"></div>
                <p><b><u>{{ $site['head_name'] }}</u></b>@if ($site['head_nip'])<br>NIP. {{ $site['head_nip'] }}@endif</p>
            </div>
        </div>
    </div>
@endforeach
</body>
</html>
