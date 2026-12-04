from pathlib import Path
import io, json, os, base64, re, hmac, logging
from threading import Lock
from uuid import UUID
from model_artifacts import artifact_hashes, infer, load_model, read_evaluation
from PIL import Image
from fastapi import FastAPI, UploadFile, File, HTTPException, Header
from pipeline import CLASSES, CONFIG, pair, rgb as prepare_rgb, extract_glcm_features

WARNING = 'Mode uji — model dummy, bukan hasil identifikasi valid'

def create_app():
    app = FastAPI()
    state = dict(model=None, error='Model belum tersedia', demo=False)
    baseline = Path(os.getenv('MODEL_ARTIFACTS', 'artifacts/active')).resolve()
    runs = Path(os.getenv('ML_RUNS_ROOT', Path(__file__).resolve().parent.parent / 'storage/app/private/experiments/runs')).resolve()
    pointer = runs / 'active.json'
    demo_mode = os.getenv('ML_DEMO') == '1'
    activation_lock = Lock()

    def candidate(run_id, expected=None):
        if run_id != 'baseline' and not re.fullmatch(r'[a-f0-9-]{36}', run_id):
            raise ValueError('ID versi tidak valid')
        folder = baseline if run_id == 'baseline' else runs / run_id
        if run_id != 'baseline':
            status = json.loads((folder / 'status.json').read_text(encoding='utf-8'))
            result = json.loads((folder / 'result.json').read_text(encoding='utf-8'))
            if status['stage'] != 'done' or artifact_hashes(folder) != result['hashes']:
                raise ValueError('Artifacts kandidat berubah atau belum selesai')
        model = load_model(folder, demo_mode, require_report=run_id != 'baseline')
        if expected is not None and model['version'] != expected:
            raise ValueError('Checksum kandidat berbeda')
        return dict(model, run_id=run_id, folder=folder)

    if not (baseline / 'START_WITHOUT_MODEL').is_file():
        try:
            state = candidate('baseline')
        except Exception as exc:
            state['error'] = f'Model belum siap: {type(exc).__name__}: {exc}'
    if pointer.is_file():
        try:
            saved = json.loads(pointer.read_text(encoding='utf-8'))
            state = candidate(saved['run_id'], saved['model_version'])
        except Exception:
            logging.exception('Gagal memulihkan versi aktif')

    def describe(current):
        ready = current['model'] is not None
        return dict(model_loaded=ready, status='ready' if ready else 'unavailable',
                    error=current['error'], is_demo=current['demo'],
                    warning=WARNING if current['demo'] else None,
                    run_id=current.get('run_id'), model_version=current.get('version'))

    @app.get('/health')
    def health():
        return describe(state)

    @app.get('/model-info')
    def model_info():
        current = state
        return dict(**describe(current),
                    class_names=CLASSES if current['model'] is not None else [],
                    feature_config=CONFIG if current['model'] is not None else None,
                    preprocessing='EXIF transpose; RGB bilinear 128x128; CNN [-1,1]; grayscale Pillow L',
                    evaluation=read_evaluation(current['folder'], current['version'])
                    if current['model'] is not None and not current['demo'] else None)

    @app.post('/activate/{run_id}')
    def activate(run_id: str, authorization: str = Header(default='')):
        nonlocal state
        token = os.getenv('ML_ACTIVATION_TOKEN')
        if not token or not hmac.compare_digest(authorization.encode(), f'Bearer {token}'.encode()):
            raise HTTPException(403, 'Aktivasi tidak diizinkan')
        with activation_lock:
            try:
                expected = None if run_id == 'baseline' else json.loads(
                    (runs / str(UUID(run_id)) / 'result.json').read_text(encoding='utf-8'))['version']
                current = candidate(run_id, expected)
                runs.mkdir(parents=True, exist_ok=True)
                temporary = pointer.with_suffix('.tmp')
                temporary.write_text(json.dumps(dict(run_id=run_id, model_version=current['version'])), encoding='utf-8')
                temporary.replace(pointer)
                state = current
            except Exception:
                logging.exception('Aktivasi gagal')
                raise HTTPException(422, 'Kandidat gagal divalidasi atau disimpan')
            return describe(current)

    @app.post('/preprocess')
    async def preprocess(image: UploadFile = File(...)):
        # Demonstrasi memakai fungsi training yang sama, tidak memerlukan model.
        data = await image.read(5*1024*1024+1)
        if len(data) > 5*1024*1024:
            raise HTTPException(413, 'Gambar maksimal 5 MB')
        try:
            with Image.open(io.BytesIO(data)) as im:
                if im.format not in ('JPEG', 'PNG') or im.width > 5000 or im.height > 5000:
                    raise ValueError()
                im.verify()
            pixels = prepare_rgb(io.BytesIO(data))
            features = extract_glcm_features(pixels)
            def preview(im):
                buffer = io.BytesIO()
                im.save(buffer, format='PNG')
                return base64.b64encode(buffer.getvalue()).decode('ascii')
            return dict(feature_names=CONFIG['feature_names'], features=features.tolist(),
                        rgb_png=preview(Image.fromarray(pixels)),
                        gray_png=preview(Image.fromarray(pixels).convert('L')),
                        config=CONFIG)
        except Exception:
            raise HTTPException(422, 'Isi gambar JPEG/PNG tidak valid')

    # ALUR 3 — GAMBAR DARI LARAVEL masuk melalui endpoint ini.
    # Urutan: validasi → pair() → model hybrid → respons ke PredictionService.
    @app.post('/predict')
    async def predict(image: UploadFile = File(...)):
        current = state
        if current['model'] is None:
            raise HTTPException(503, 'Model belum tersedia atau artifacts tidak konsisten. Periksa /health.')
        # 3A. Batasi jumlah byte yang dibaca dan verifikasi isi gambar.
        data = await image.read(5*1024*1024+1)
        if len(data) > 5*1024*1024:
            raise HTTPException(413, 'Gambar maksimal 5 MB')
        try:
            with Image.open(io.BytesIO(data)) as im:
                if im.format not in ('JPEG','PNG') or im.width*im.height > 25000000:
                    raise ValueError()
                im.verify()
            # 3B. Satu pipeline untuk dua input; lihat ALUR 4 di pipeline.py.
            rgb, glcm = pair(io.BytesIO(data), current['mean'], current['scale'])
        except Exception:
            raise HTTPException(422, 'Isi gambar JPEG/PNG tidak valid')
        try:
            # 3C. Jalankan model tersimpan: CNN membaca RGB, cabang GLCM membaca 24 fitur.
            # Ini inferensi, bukan training ulang. Output berisi enam skor softmax.
            scores = infer(current['model'], rgb, glcm)
        except Exception:
            raise HTTPException(503, 'Inferensi model gagal')
        # 3D. Ambil kelas dengan skor terbesar; skor ini bukan akurasi penelitian.
        # Respons kembali ke Laravel langkah 2B, lalu disimpan pada langkah 1C.
        index = int(scores.argmax())
        return dict(predicted_class=CLASSES[index], confidence=float(scores[index]), scores=dict(zip(CLASSES,map(float,scores))), model_version=current['version'], is_demo=current['demo'], warning=WARNING if current['demo'] else None)
    return app

app = create_app()
