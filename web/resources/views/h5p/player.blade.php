<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $material->title }}</title>
    <style>
        html, body { margin: 0; background: #fff; font-family: system-ui, -apple-system, sans-serif; }
        #h5p { padding: 8px; }
        #status { padding: 24px; text-align: center; color: #687176; font-size: 14px; }
    </style>
</head>
<body>
    <div id="status">Memuat konten interaktif…</div>
    <div id="h5p"></div>

    <script src="/vendor/h5p-standalone/main.bundle.js"></script>
    <script>
        (function () {
            var materialId = {{ $material->id }};

            // Kirim pesan ke app: JS channel "PKBM" (Android/iOS WebView) atau postMessage (versi web, iframe)
            function kirim(data) {
                data.type = 'pkbm-h5p';
                data.materialId = materialId;
                var json = JSON.stringify(data);
                if (window.PKBM && window.PKBM.postMessage) window.PKBM.postMessage(json);
                if (window.parent && window.parent !== window) window.parent.postMessage(json, '*');
            }

            new H5PStandalone.H5P(document.getElementById('h5p'), {
                h5pJsonPath: '/storage/{{ $material->h5p_dir }}',
                frameJs: '/vendor/h5p-standalone/frame.bundle.js',
                frameCss: '/vendor/h5p-standalone/styles/h5p.css',
                frame: false,
                icon: false,
                fullScreen: true,
                reportingIsEnabled: true,
            }).then(function () {
                document.getElementById('status').remove();
                kirim({ event: 'loaded' });
                H5P.externalDispatcher.on('xAPI', function (event) {
                    var st = event.data && event.data.statement;
                    var verb = event.getVerb && event.getVerb();
                    var parent = st && st.context && st.context.contextActivities && st.context.contextActivities.parent;
                    // Hanya skor akhir konten utama, bukan tiap sub-soal di dalamnya
                    if (!st || !st.result || !st.result.score || parent) return;
                    if (verb !== 'completed' && verb !== 'answered') return;
                    kirim({
                        event: 'score',
                        score: st.result.score.raw || 0,
                        max: st.result.score.max || 0,
                    });
                });
            }).catch(function (e) {
                document.getElementById('status').textContent = 'Konten interaktif gagal dimuat.';
                kirim({ event: 'error', message: String(e) });
            });
        })();
    </script>
</body>
</html>
