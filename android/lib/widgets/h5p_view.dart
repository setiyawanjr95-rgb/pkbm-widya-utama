// Pemutar konten H5P: WebView di Android/iOS, iframe di versi web.
// Halaman /h5p/{materi} mengirim pesan JSON (event: loaded / score / error) ke [onMessage].
export 'h5p_view_io.dart' if (dart.library.js_interop) 'h5p_view_web.dart';
