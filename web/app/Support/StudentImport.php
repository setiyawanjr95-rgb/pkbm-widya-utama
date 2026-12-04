<?php

namespace App\Support;

use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Import warga belajar dari Excel/CSV. Baris pertama = judul kolom.
 * Kolom wajib: Nama, NISN, Paket, Kelas. Opsional: No HP, Alamat, Email, Password.
 * NISN yang sudah ada = data diperbarui (password tidak diubah); NISN baru = akun dibuat.
 */
final class StudentImport
{
    public const COLUMNS = ['Nama', 'NISN', 'Paket', 'Kelas', 'No HP', 'Alamat', 'Email', 'Password'];

    /** Template kosong + satu baris contoh. */
    public static function template(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Warga Belajar');
        $writer->addRow(Row::fromValues(self::COLUMNS, (new Style)->setFontBold()));
        $writer->addRow(Row::fromValues(['Contoh Nama Siswa', '0012345678', 'C', '10', '081234567890', 'Jl. Contoh No. 1', '', '']));
        $writer->close();

        return $path;
    }

    /**
     * @return array{created: int, updated: int, errors: array<int, string>}
     */
    public static function run(string $path, string $defaultPassword): array
    {
        $result = ['created' => 0, 'updated' => 0, 'errors' => []];
        $rows = self::read($path);
        if ($rows === []) {
            $result['errors'][] = 'File kosong atau judul kolom tidak dikenali. Pakai template dari tombol "Unduh template".';

            return $result;
        }

        foreach ($rows as $line => $r) {
            $name = trim((string) ($r['nama'] ?? ''));
            $nisn = preg_replace('/\s+/', '', (string) ($r['nisn'] ?? ''));
            $paket = self::paket((string) ($r['paket'] ?? ''));
            $kelas = $paket ? self::kelas($paket, (string) ($r['kelas'] ?? '')) : null;

            $error = match (true) {
                $name === '' => 'nama kosong',
                $nisn === '' => 'NISN kosong',
                strlen($nisn) > 20 => 'NISN terlalu panjang',
                $paket === null => 'paket "'.($r['paket'] ?? '').'" tidak dikenali (isi A, B, atau C)',
                $kelas === null => 'kelas "'.($r['kelas'] ?? '').'" tidak cocok dengan '.$paket,
                default => null,
            };
            $email = trim((string) ($r['email'] ?? '')) ?: null;
            if (! $error && $email && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'email tidak valid';
            }
            if (! $error && $email && User::where('email', $email)
                ->whereDoesntHave('student', fn ($q) => $q->where('nisn', $nisn))->exists()) {
                $error = 'email sudah dipakai akun lain';
            }
            if ($error) {
                $result['errors'][] = "Baris {$line}: {$error}";

                continue;
            }

            $data = ['paket' => $paket, 'kelas' => $kelas];
            foreach (['no hp' => 'phone', 'alamat' => 'address'] as $col => $field) {
                if (filled($r[$col] ?? null)) {
                    $data[$field] = trim((string) $r[$col]);
                }
            }

            DB::transaction(function () use ($nisn, $name, $email, $data, $r, $defaultPassword, &$result) {
                $student = Student::where('nisn', $nisn)->first();
                if ($student) {
                    $student->user->update(array_filter(['name' => $name, 'email' => $email]));
                    $student->update($data);
                    $result['updated']++;

                    return;
                }
                $password = trim((string) ($r['password'] ?? ''));
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => strlen($password) >= 6 ? $password : $defaultPassword,
                    'role' => 'student',
                ]);
                Student::create([...$data, 'user_id' => $user->id, 'nisn' => $nisn, 'active' => true]);
                $result['created']++;
            });
        }

        return $result;
    }

    /** Baris data (nomor baris di file => kolom huruf kecil => nilai), mulai dari baris kedua. */
    private static function read(string $path): array
    {
        $isCsv = str_ends_with(strtolower($path), '.csv') || str_ends_with(strtolower($path), '.txt');
        if ($isCsv) {
            $options = new CsvOptions;
            $first = (string) fgets(fopen($path, 'r'));
            $options->FIELD_DELIMITER = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
            $reader = new CsvReader($options);
        } else {
            $reader = new XlsxReader;
        }
        $reader->open($path);

        $rows = [];
        $header = null;
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $i => $row) {
                $values = array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v, $row->toArray());
                if ($header === null) {
                    $header = array_map(fn ($v) => self::headerKey((string) $v), $values);
                    if (! in_array('nama', $header, true) || ! in_array('nisn', $header, true)) {
                        $reader->close();

                        return [];
                    }

                    continue;
                }
                if (collect($values)->filter(fn ($v) => trim((string) $v) !== '')->isEmpty()) {
                    continue;
                }
                $item = [];
                foreach ($header as $col => $key) {
                    $item[$key] = $values[$col] ?? '';
                }
                $rows[$i] = $item;
            }
            break; // hanya sheet pertama
        }
        $reader->close();

        return $rows;
    }

    private static function headerKey(string $v): string
    {
        $k = trim(mb_strtolower(preg_replace("/^\xEF\xBB\xBF/", '', $v)));

        return match (true) {
            in_array($k, ['nama', 'nama lengkap', 'nama siswa', 'nama warga belajar'], true) => 'nama',
            in_array($k, ['no hp', 'no. hp', 'hp', 'telepon', 'no telepon', 'nomor hp', 'whatsapp', 'no wa'], true) => 'no hp',
            default => $k,
        };
    }

    /** "C", "Paket C", "paket c", "SMA" => "Paket C". */
    public static function paket(string $v): ?string
    {
        $v = strtoupper(trim($v));
        $v = preg_replace('/^PAKET\s*/', '', $v);

        return match ($v) {
            'A', 'SD' => 'Paket A',
            'B', 'SMP' => 'Paket B',
            'C', 'SMA' => 'Paket C',
            default => null,
        };
    }

    /** "10", "Kelas 10", "X" => "Kelas 10" (harus ada di paketnya). */
    public static function kelas(string $paket, string $v): ?string
    {
        $v = strtoupper(trim(preg_replace('/^kelas\s*/i', '', trim($v))));
        $roman = ['I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5, 'VI' => 6, 'VII' => 7, 'VIII' => 8,
            'IX' => 9, 'X' => 10, 'XI' => 11, 'XII' => 12];
        $n = ctype_digit($v) ? (int) $v : ($roman[$v] ?? null);
        $kelas = $n ? "Kelas {$n}" : null;

        return $kelas && in_array($kelas, Student::KELAS[$paket] ?? [], true) ? $kelas : null;
    }
}
