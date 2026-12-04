from pathlib import Path
import argparse, hashlib, json, random
import numpy as np
from PIL import Image, ImageOps
from pillow_heif import register_heif_opener
register_heif_opener()
from skimage.feature import graycomatrix, graycoprops

CLASSES = ['dryness','fungal-disease','magnesium-deficiency','scale-insect','ganoderma','marasmius-palmivorus']
CONFIG = dict(schema='glcm-v1', size=[128,128], levels=256, distance=1, angles=[0,45,90,135], symmetric=True, normed=True,
              feature_names=[f'{f}_{a}' for f in ['contrast','correlation','energy','homogeneity','entropy','dissimilarity'] for a in [0,45,90,135]])

def save(path, obj):
    Path(path).write_text(json.dumps(obj, indent=2), encoding='utf-8')

# PREPROCESSING GAMBAR: koreksi orientasi EXIF, ubah RGB, resize 128 × 128.
# RGB adalah format tiga kanal warna, bukan metode klasifikasi tambahan.
def rgb(path):
    with Image.open(path) as im:
        return np.array(ImageOps.exif_transpose(im).convert('RGB').resize(tuple(CONFIG['size']), Image.Resampling.BILINEAR))

# EKSTRAKSI TEKSTUR: gambar RGB yang sama diubah menjadi grayscale.
# Enam jenis fitur × empat sudut = 24 angka, dengan urutan sesuai CONFIG.
def extract_glcm_features(image):
    gray = np.array(Image.fromarray(image).convert('L'))
    p = graycomatrix(gray, [1], np.deg2rad(CONFIG['angles']), levels=256, symmetric=True, normed=True)
    values = []
    for name in ['contrast','correlation','energy','homogeneity','entropy','dissimilarity']:
        if name == 'entropy':
            values.extend((-np.sum(p * np.log2(np.maximum(p, np.finfo(float).tiny)), axis=(0,1))).ravel())
        else:
            values.extend(graycoprops(p, name).ravel())
    return np.asarray(values, dtype=np.float32)

# ALUR 4 — DUA INPUT DARI SATU GAMBAR; dipanggil API pada langkah 3B.
# Fungsi ini juga dipakai training/evaluasi agar preprocessing konsisten.
# rng hanya diberikan saat augmentasi training; inference tanpa augmentasi.
def pair(path, mean, scale, rng=None):
    image = rgb(path)
    if rng is not None:
        image = np.rot90(image, int(rng.integers(4))).copy()
        if rng.random() < .5:
            image = image[:, ::-1].copy()
    features = extract_glcm_features(image)
    # Input CNN dinormalisasi ke [-1,1]; fitur GLCM memakai mean/scale dari train.
    # Selesai: kembali ke API langkah 3C untuk menjalankan model.
    return image.astype('float32') / 127.5 - 1, (features - mean) / scale

def prepare(args):
    rows, seen, counts = [], {}, {}
    root = Path(args.root).resolve()
    for label in CLASSES:
        files = sorted(p for p in (root / label).rglob('*') if p.suffix.lower() in ['.jpg','.jpeg','.png','.heic','.heif'])
        items = []
        for path in files:
            image = rgb(path)
            checksum = hashlib.sha256(path.read_bytes()).hexdigest()
            pixels = hashlib.sha256(image.tobytes()).hexdigest()
            if pixels in seen:
                raise ValueError(f'Duplicate decoded image: {path} and {seen[pixels]}')
            seen[pixels] = str(path)
            items.append(dict(path=str(path), label=label, source=args.source, checksum_sha256=checksum, pixel_sha256=pixels))
        random.Random(42).shuffle(items)
        n = len(items)
        counts[label] = n
        nv = max(1, round(n * .15)) if n >= 3 else 0
        nt = nv
        for i, item in enumerate(items):
            item['split'] = 'validation' if i < nv else 'test' if i < nv+nt else 'train'
        rows.extend(items)
    result = dict(seed=42, requested_ratios=[.70,.15,.15], counts=counts, rows=rows,
                  warnings=[f'{k}: {n} images; insufficient or unstable holdout' for k,n in counts.items() if n < 20])
    save(args.manifest, result)
    print(json.dumps({k:v for k,v in result.items() if k != 'rows'}, indent=2))

def load_manifest(path):
    data = json.loads(Path(path).read_text(encoding='utf-8'))
    seen = set()
    for row in data['rows']:
        if row['label'] not in CLASSES or row['split'] not in ['train','validation','test']:
            raise ValueError('Invalid label/split')
        if hashlib.sha256(Path(row['path']).read_bytes()).hexdigest() != row['checksum_sha256']:
            raise ValueError('Dataset changed; prepare again')
        key = hashlib.sha256(rgb(row['path']).tobytes()).hexdigest()
        if key in seen:
            raise ValueError('Duplicate image')
        seen.add(key)
    for split in ['train','validation','test']:
        if any(not any(r['label']==c and r['split']==split for r in data['rows']) for c in CLASSES):
            raise ValueError(f'Every class needs data in {split}; at least 3 unique images/class required')
    return data

def run(args):
    import tensorflow as tf
    from sklearn.metrics import confusion_matrix, classification_report, accuracy_score
    tf.keras.utils.set_random_seed(42)
    data = load_manifest(args.manifest)
    out = Path(args.artifacts)
    out.mkdir(parents=True, exist_ok=True)
    train = [r for r in data['rows'] if r['split']=='train']
    if args.command == 'train':
        if (out/'model.keras').exists():
            raise ValueError('Use a new artifacts directory for a new experiment')
        # NORMALISASI: statistik dihitung hanya dari train untuk mencegah kebocoran data.
        features = np.stack([extract_glcm_features(rgb(r['path'])) for r in train])
        mean, scale = features.mean(0), features.std(0)
        scale[scale==0] = 1
        save(out/'normalization.json', dict(mean=mean.tolist(), scale=scale.tolist()))
        save(out/'class_names.json', CLASSES)
        save(out/'feature_config.json', CONFIG)
        save(out/'manifest.json', data)
        save(out/'experiment.json', dict(seed=42, epochs=args.epochs, batch_size=16, weights=args.weights, tensorflow=tf.__version__, numpy=np.__version__))
    else:
        if json.loads((out/'manifest.json').read_text()) != data:
            raise ValueError('Evaluation manifest differs from training snapshot')
        norm = json.loads((out/'normalization.json').read_text())
        mean, scale = np.array(norm['mean']), np.array(norm['scale'])
    def dataset(split, augment=False):
        rows = [r for r in data['rows'] if r['split']==split]
        rng = np.random.default_rng(42)
        def generate():
            order = rng.permutation(len(rows)) if augment else range(len(rows))
            for i in order:
                r = rows[i]
                im, gl = pair(r['path'], mean, scale, rng if augment else None)
                yield {'image_input':im, 'glcm_input':gl.astype('float32')}, np.int32(CLASSES.index(r['label']))
        return tf.data.Dataset.from_generator(generate, output_signature=({'image_input':tf.TensorSpec((128,128,3),tf.float32),'glcm_input':tf.TensorSpec((24,),tf.float32)},tf.TensorSpec((),tf.int32))).apply(tf.data.experimental.assert_cardinality(len(rows))).batch(16)
    if args.command == 'train':
        # ARSITEKTUR HYBRID — dibuat melalui CLI training, bukan controller Laravel.
        # A. Dua pintu masuk: citra RGB 128x128x3 dan vektor GLCM 24 angka.
        image = tf.keras.Input((128,128,3), name='image_input')
        glcm = tf.keras.Input((24,), name='glcm_input')
        # B. Inilah CNN-nya: MobileNetV2 mengambil ciri visual tanpa kepala klasifikasi bawaan.
        base = tf.keras.applications.MobileNetV2(input_shape=(128,128,3), include_top=False, weights='imagenet' if args.weights=='imagenet' else None)
        # Bobot ImageNet dibekukan; weights=none berarti belajar dari awal.
        base.trainable = args.weights=='none'
        visual = tf.keras.layers.GlobalAveragePooling2D()(base(image, training=False))
        # C. Gabungkan ciri visual CNN dan fitur GLCM; keduanya dipakai untuk prediksi.
        fused = tf.keras.layers.Concatenate()([visual, glcm])
        hidden = tf.keras.layers.Dense(64, activation='relu')(fused)
        # D. Kepala klasifikasi menghasilkan enam skor sesuai urutan CLASSES.
        output = tf.keras.layers.Dense(6, activation='softmax')(hidden)
        model = tf.keras.Model([image,glcm], output)
        model.compile(optimizer=tf.keras.optimizers.Adam(1e-3), loss='sparse_categorical_crossentropy', metrics=['accuracy'])
        # TRAINING: augmentasi hanya train; jalankan seluruh epoch yang dipilih.
        history = model.fit(dataset('train',True), validation_data=dataset('validation'), epochs=args.epochs)
        model.save(out/'model.keras')
        save(out/'training_history.json', history.history)
        print('Model saved. Run evaluate once after validation selection.')
    else:
        # EVALUASI: test dipakai setelah pemilihan model, tanpa augmentasi.
        # Metrik berasal dari label test aktual, bukan confidence satu gambar.
        model = tf.keras.models.load_model(out/'model.keras')
        predicted = model.predict(dataset('test')).argmax(1)
        actual = [CLASSES.index(r['label']) for r in data['rows'] if r['split']=='test']
        report = classification_report(actual,predicted,labels=list(range(6)),target_names=CLASSES, output_dict=True,zero_division=0)
        save(out/'metrics.json', dict(model_version=hashlib.sha256((out/'model.keras').read_bytes()).hexdigest(),history_sha256=hashlib.sha256((out/'training_history.json').read_bytes()).hexdigest(),accuracy=accuracy_score(actual,predicted),confusion_matrix=confusion_matrix(actual,predicted,labels=list(range(6))).tolist(),class_names=CLASSES,report=report))

if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    sub = parser.add_subparsers(dest='command', required=True)
    p = sub.add_parser('prepare')
    p.add_argument('--root', required=True)
    p.add_argument('--source', required=True, help='Actual provenance; use separate curated dataset with one documented source or mixed source description')
    p.add_argument('--manifest', default='manifest.json')
    for name in ['train','evaluate']:
        p = sub.add_parser(name)
        p.add_argument('--manifest', default='manifest.json')
        p.add_argument('--artifacts', default='artifacts/run1')
        p.add_argument('--epochs', type=int, default=30)
        p.add_argument('--weights', choices=['imagenet','none'], default='imagenet')
    args = parser.parse_args()
    prepare(args) if args.command=='prepare' else run(args)