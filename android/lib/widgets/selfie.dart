import 'package:file_picker/file_picker.dart';
import 'package:image_picker/image_picker.dart';

/// Buka kamera depan untuk selfie (tidak bisa pilih dari galeri).
/// null = dibatalkan. Ukuran dikecilkan supaya cepat terkirim.
Future<PlatformFile?> takeSelfie() async {
  final x = await ImagePicker().pickImage(
    source: ImageSource.camera,
    preferredCameraDevice: CameraDevice.front,
    maxWidth: 1080,
    maxHeight: 1080,
    imageQuality: 85,
  );
  if (x == null) return null;
  final bytes = await x.readAsBytes();
  final name = x.name.toLowerCase().endsWith('.png') ? 'selfie.png' : 'selfie.jpg';
  return PlatformFile(name: name, size: bytes.length, bytes: bytes);
}
