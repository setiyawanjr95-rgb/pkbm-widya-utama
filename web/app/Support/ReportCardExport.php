<?php

namespace App\Support;

use App\Models\Course;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/** Ekspor nilai rapor satu kelas ke Excel: sheet ringkas (nilai akhir) + sheet rincian per kategori. */
final class ReportCardExport
{
    /**
     * @param  Collection<int, Course>  $courses
     * @param  Collection<int, array>  $rows  dari ReportCards::rows()
     * @return string path file sementara (.xlsx)
     */
    public static function xlsx(Semester $semester, Collection $courses, Collection $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'rapor').'.xlsx';
        $bold = (new Style)->setFontBold();
        $writer = new Writer;
        $writer->openToFile($path);

        $writer->getCurrentSheet()->setName('Nilai Akhir');
        $writer->addRow(Row::fromValues(['Semester', $semester->label()]));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['No', 'Nama', 'NISN', ...$courses->pluck('name')->all(), 'Rata-rata', 'Catatan'], $bold));
        foreach ($rows->values() as $i => $r) {
            $writer->addRow(Row::fromValues([
                $i + 1, $r['student']->user->name, $r['student']->nisn,
                ...$courses->map(fn (Course $c) => $r['scores'][$c->id]['final'] ?? '')->all(),
                $r['average'] ?? '', $r['note'] ?? '',
            ]));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Rincian');
        $writer->addRow(Row::fromValues(['Nama', 'NISN', 'Mapel', 'Bobot T/K/U', 'KKM', 'Rata-rata Tugas', 'Rata-rata Kuis',
            'Rata-rata Ujian', 'Nilai Akhir', 'Predikat'], $bold));
        foreach ($rows as $r) {
            foreach ($courses as $c) {
                $s = $r['scores'][$c->id];
                $writer->addRow(Row::fromValues([
                    $r['student']->user->name, $r['student']->nisn, $c->name,
                    "{$c->weight_tugas}/{$c->weight_kuis}/{$c->weight_ujian}", $c->kkm,
                    $s['tugas'] ?? '', $s['kuis'] ?? '', $s['ujian'] ?? '', $s['final'] ?? '',
                    $s['predicate'] ? $s['predicate'].' ('.ReportCard::PREDICATES[$s['predicate']].')' : '',
                ]));
            }
        }
        $writer->close();

        return $path;
    }
}
