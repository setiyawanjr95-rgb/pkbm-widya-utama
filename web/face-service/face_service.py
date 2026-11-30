#!/usr/bin/env python3
"""Service pengenal wajah untuk absen PKBM (hanya didengar di 127.0.0.1, dipanggil Laravel).

POST /embed  body = file gambar (jpg/png)  ->  {"faces": n, "embedding": [128 angka] | null}
GET  /health                               ->  {"ok": true}

Deteksi wajah: YuNet, ciri wajah: SFace (model OpenCV Zoo, jalan di CPU).
Pencocokan (cosine similarity) dilakukan di Laravel: app/Support/FaceVerifier.php.
"""
import json
import os
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

import cv2
import numpy as np

MODEL_DIR = os.environ.get('FACE_MODEL_DIR', '/opt/pkbm-face/models')
HOST = os.environ.get('FACE_HOST', '127.0.0.1')
PORT = int(os.environ.get('FACE_PORT', '8765'))
MAX_BYTES = 10 * 1024 * 1024
MAX_SIDE = 800

detector = cv2.FaceDetectorYN.create(
    os.path.join(MODEL_DIR, 'face_detection_yunet_2023mar.onnx'), '', (320, 320), 0.8, 0.3, 5000)
recognizer = cv2.FaceRecognizerSF.create(
    os.path.join(MODEL_DIR, 'face_recognition_sface_2021dec.onnx'), '')
lock = threading.Lock()  # model dnn OpenCV tidak aman dipakai banyak thread sekaligus


def detect(img):
    h, w = img.shape[:2]
    detector.setInputSize((w, h))
    _, faces = detector.detect(img)
    return [] if faces is None else list(faces)


def embed(data: bytes) -> dict:
    img = cv2.imdecode(np.frombuffer(data, np.uint8), cv2.IMREAD_COLOR)  # ikut orientasi EXIF
    if img is None:
        return {'error': 'Gambar tidak bisa dibaca'}
    scale = MAX_SIDE / max(img.shape[:2])
    if scale < 1:
        img = cv2.resize(img, None, fx=scale, fy=scale, interpolation=cv2.INTER_AREA)

    with lock:
        faces = []
        # Kalau kamera menyimpan foto miring tanpa info EXIF, coba putar.
        for rot in (None, cv2.ROTATE_90_CLOCKWISE, cv2.ROTATE_90_COUNTERCLOCKWISE, cv2.ROTATE_180):
            candidate = img if rot is None else cv2.rotate(img, rot)
            faces = detect(candidate)
            if faces:
                img = candidate
                break
        if not faces:
            return {'faces': 0, 'embedding': None}
        face = max(faces, key=lambda f: f[2] * f[3])  # wajah terbesar
        aligned = recognizer.alignCrop(img, face)
        feature = recognizer.feature(aligned).flatten()

    return {
        'faces': len(faces),
        'embedding': [round(float(x), 6) for x in feature],
        'confidence': round(float(face[-1]), 3),
        'face_width_ratio': round(float(face[2]) / img.shape[1], 3),
    }


class Handler(BaseHTTPRequestHandler):
    def _json(self, code, payload):
        body = json.dumps(payload).encode()
        self.send_response(code)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self):
        if self.path == '/health':
            self._json(200, {'ok': True})
        else:
            self._json(404, {'error': 'not found'})

    def do_POST(self):
        if self.path != '/embed':
            return self._json(404, {'error': 'not found'})
        length = int(self.headers.get('Content-Length') or 0)
        if length <= 0 or length > MAX_BYTES:
            return self._json(413, {'error': 'Ukuran gambar tidak valid'})
        try:
            result = embed(self.rfile.read(length))
        except Exception as e:  # jangan sampai service mati karena satu gambar aneh
            return self._json(500, {'error': str(e)})
        self._json(422 if 'error' in result else 200, result)

    def log_message(self, fmt, *args):
        pass  # jangan tulis log tiap request (berisi data siswa)


if __name__ == '__main__':
    print(f'pkbm-face jalan di {HOST}:{PORT}', flush=True)
    ThreadingHTTPServer((HOST, PORT), Handler).serve_forever()
