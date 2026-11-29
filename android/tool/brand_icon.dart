// Dipakai script build (deploy/apply-branding.py): ubah logo dari panel admin jadi
// ikon persegi berlatar putih (iPhone menampilkan bagian transparan sebagai hitam).
//
//   dart run tool/brand_icon.dart <logo masukan> <ikon.png keluaran> [ukuran=1024] [padding=0.12]
import 'dart:io';

import 'package:image/image.dart' as img;

void main(List<String> args) {
  if (args.length < 2) {
    stderr.writeln('Pakai: dart run tool/brand_icon.dart <masukan> <keluaran.png> [ukuran] [padding]');
    exit(64);
  }
  final logo = img.decodeImage(File(args[0]).readAsBytesSync());
  if (logo == null) {
    stderr.writeln('Logo tidak bisa dibaca (pakai PNG/JPG/WebP).');
    exit(65);
  }
  final size = args.length > 2 ? int.parse(args[2]) : 1024;
  final padding = args.length > 3 ? double.parse(args[3]) : 0.12;

  final box = (size * (1 - 2 * padding)).round();
  final scale = box / (logo.width > logo.height ? logo.width : logo.height);
  final resized = img.copyResize(logo,
      width: (logo.width * scale).round(),
      height: (logo.height * scale).round(),
      interpolation: img.Interpolation.average);

  final canvas = img.Image(width: size, height: size, numChannels: 4);
  img.fill(canvas, color: img.ColorRgba8(255, 255, 255, 255));
  img.compositeImage(canvas, resized,
      dstX: (size - resized.width) ~/ 2, dstY: (size - resized.height) ~/ 2);
  File(args[1]).writeAsBytesSync(img.encodePng(canvas));
  stdout.writeln('Ikon ${size}x$size dibuat: ${args[1]}');
}
