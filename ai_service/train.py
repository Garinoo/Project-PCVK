from pathlib import Path

import cv2
import joblib
import numpy as np

from skimage.feature import local_binary_pattern
from sklearn.metrics import (
    accuracy_score,
    classification_report,
    confusion_matrix
)
from sklearn.model_selection import train_test_split
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler
from sklearn.svm import SVC


BASE_DIR = Path(__file__).resolve().parent

DATASET_DIR = BASE_DIR / "dataset"
MODEL_DIR = BASE_DIR / "models"
MODEL_OUT = MODEL_DIR / "eye_state_svm.pkl"

IMG_SIZE = (64, 64)

RADIUS = 1
N_POINTS = 8 * RADIUS
N_BINS = N_POINTS + 2

VALID_EXTENSIONS = {".png", ".jpg", ".jpeg", ".bmp"}

EXPECTED_CLASSES = {
    "close_look",
    "forward_look",
    "left_look",
    "right_look"
}


def extract_features(img_path: Path):
    gray = cv2.imread(str(img_path), cv2.IMREAD_GRAYSCALE)

    if gray is None:
        return None

    resized = cv2.resize(gray, IMG_SIZE)

    lbp = local_binary_pattern(
        resized,
        N_POINTS,
        RADIUS,
        method="uniform"
    )

    histogram, _ = np.histogram(
        lbp.ravel(),
        bins=np.arange(0, N_BINS + 1),
        range=(0, N_BINS)
    )

    histogram = histogram.astype("float32")
    histogram /= histogram.sum() + 1e-7

    return histogram


def main():

    if not DATASET_DIR.exists():
        raise FileNotFoundError(
            f"Folder dataset tidak ditemukan: {DATASET_DIR}"
        )

    X = []
    y = []

    print("=== PEMERIKSAAN DATASET ===")

    class_dirs = [
        folder for folder in sorted(DATASET_DIR.iterdir())
        if folder.is_dir()
    ]

    found_classes = {folder.name for folder in class_dirs}

    if found_classes != EXPECTED_CLASSES:
        raise ValueError(
            f"Folder kelas tidak sesuai.\n"
            f"Diharapkan: {sorted(EXPECTED_CLASSES)}\n"
            f"Ditemukan: {sorted(found_classes)}"
        )

    for class_dir in class_dirs:

        label = class_dir.name

        files = [
            path for path in class_dir.rglob("*")
            if path.suffix.lower() in VALID_EXTENSIONS
        ]

        print(f"{label}: {len(files)} gambar ditemukan")

        for img_path in files:

            features = extract_features(img_path)

            if features is not None:
                X.append(features)
                y.append(label)

    if not X:
        raise ValueError(
            "Tidak ada gambar valid dalam dataset."
        )

    X = np.array(X)
    y = np.array(y)

    unique_classes, class_counts = np.unique(
        y,
        return_counts=True
    )

    print("\n=== JUMLAH DATA VALID ===")
    print("Total gambar:", len(X))

    for label, count in zip(unique_classes, class_counts):
        print(f"{label}: {count}")

    if len(unique_classes) != 4:
        raise ValueError(
            "Dataset harus memiliki tepat empat kelas."
        )

    if np.min(class_counts) < 2:
        raise ValueError(
            "Setiap kelas minimal harus memiliki dua gambar."
        )

    X_train, X_test, y_train, y_test = train_test_split(
        X,
        y,
        test_size=0.2,
        random_state=42,
        stratify=y
    )

    print("\nJumlah data training:", len(X_train))
    print("Jumlah data testing:", len(X_test))

    model = make_pipeline(
        StandardScaler(),
        SVC(
            kernel="rbf",
            C=10.0,
            gamma="scale",
            probability=True,
            random_state=42
        )
    )

    print("\nMemulai training LBP + SVM...")

    model.fit(X_train, y_train)

    predictions = model.predict(X_test)

    print("\n=== EVALUASI MODEL ===")

    accuracy = accuracy_score(y_test, predictions)

    print("Accuracy:", round(accuracy, 4))

    print("\nConfusion Matrix:")

    print(confusion_matrix(
        y_test,
        predictions,
        labels=sorted(EXPECTED_CLASSES)
    ))

    print("\nClassification Report:")

    print(classification_report(
        y_test,
        predictions,
        labels=sorted(EXPECTED_CLASSES),
        target_names=sorted(EXPECTED_CLASSES),
        digits=4,
        zero_division=0
    ))

    MODEL_DIR.mkdir(parents=True, exist_ok=True)

    joblib.dump(model, MODEL_OUT)

    print("\n=== TRAINING SELESAI ===")
    print(f"Model berhasil disimpan: {MODEL_OUT}")


if __name__ == "__main__":
    main()