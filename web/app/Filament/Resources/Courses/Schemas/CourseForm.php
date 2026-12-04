<?php

namespace App\Filament\Resources\Courses\Schemas;

use App\Models\Course;
use App\Models\Student;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class CourseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->label('Nama mapel')->required()->maxLength(255),
                        Select::make('tutor_id')->label('Akun tutor')
                            ->relationship('tutorUser', 'name', fn ($query) => $query->where('role', 'tutor'))
                            ->searchable()->preload()
                            ->helperText('Tutor ini bisa kelola materi, tugas, nilai & absen mapel ini lewat app.'),
                        TextInput::make('tutor')->label('Nama tutor di app')->maxLength(255)
                            ->placeholder('Kosongkan = nama akun tutor'),
                        Select::make('paket')->options(Student::PAKET)->required()->live()
                            ->afterStateUpdated(fn (Set $set) => $set('kelas', null)),
                        Select::make('kelas')->required()
                            ->options(fn (Get $get) => Student::kelasOptions($get('paket')))
                            ->helperText('Mapel otomatis muncul di app untuk warga belajar paket & kelas ini.'),
                        Select::make('icon')->label('Ikon di app')->options(Course::ICONS)->default('book')->required(),
                        Select::make('color')->label('Warna di app')->options(Course::COLORS)->default('primary')->required(),
                        Textarea::make('description')->label('Deskripsi')->rows(3)->columnSpanFull(),
                        Toggle::make('finished')->label('Sudah selesai')
                            ->helperText('Mapel selesai pindah ke tab "Selesai" di app.'),
                        Toggle::make('sequential')->label('Materi harus berurutan')
                            ->helperText('Materi berikutnya terkunci sampai materi sebelumnya selesai (urut sesuai kolom Urutan).'),
                    ]),
                Section::make('Nilai rapor')
                    ->description('Nilai akhir = rata-rata Tugas, Kuis, dan Ujian dikali bobot. Jumlah bobot harus 100. '
                        .'Kalau satu kategori belum ada nilainya, bobotnya dibagi ke kategori lain.')
                    ->columnSpanFull()
                    ->columns(4)
                    ->schema([
                        TextInput::make('weight_tugas')->label('Bobot Tugas (%)')->numeric()->minValue(0)->maxValue(100)
                            ->default(30)->required(),
                        TextInput::make('weight_kuis')->label('Bobot Kuis (%)')->numeric()->minValue(0)->maxValue(100)
                            ->default(20)->required(),
                        TextInput::make('weight_ujian')->label('Bobot Ujian (%)')->numeric()->minValue(0)->maxValue(100)
                            ->default(50)->required()
                            ->rule(fn (Get $get) => function (string $attribute, $value, \Closure $fail) use ($get) {
                                if ((int) $get('weight_tugas') + (int) $get('weight_kuis') + (int) $value !== 100) {
                                    $fail('Jumlah bobot Tugas + Kuis + Ujian harus 100.');
                                }
                            }),
                        TextInput::make('kkm')->label('KKM')->numeric()->minValue(0)->maxValue(100)->default(70)->required()
                            ->helperText('Di bawah KKM = predikat D.'),
                    ]),
            ]);
    }
}
