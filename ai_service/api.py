import io
from pathlib import Path

import cv2
import joblib
import numpy as np
from fastapi import FastAPI, File, UploadFile
from fastapi.middleware.cors import CORSMiddleware
from skimage.feature import local_binary_pattern
from sklearn.dummy import DummyClassifier

app = FastAPI(title="Eye State Classification API (LBP + SVM)")

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_methods=["*"],
    allow_headers=["*"],
)

MODEL_PATH = Path(__file__).parent / "svm_lbp_model.pkl"
IMG_SIZE = (64, 64)  # (width, height) - samakan dengan saat training
RADIUS = 1
N_POINTS = 8 * RADIUS


def extract_lbp_histogram(image_bytes: bytes) -> np.ndarray:
    np_arr = np.frombuffer(image_bytes, np.uint8)
    gray = cv2.imdecode(np_arr, cv2.IMREAD_GRAYSCALE)
    if gray is None:
        raise ValueError("Gambar tidak dapat dibaca")

    resized = cv2.resize(gray, IMG_SIZE)
    lbp = local_binary_pattern(resized, N_POINTS, RADIUS, method="uniform")

    n_bins = N_POINTS + 2  # untuk uniform LBP dengan P=8 -> 10 bins
    hist, _ = np.histogram(lbp.ravel(), bins=n_bins, range=(0, n_bins), density=True)
    return hist.reshape(1, -1)


def load_or_fallback_model():
    if MODEL_PATH.exists():
        return joblib.load(MODEL_PATH), True

    # Fallback sementara jika svm_lbp_model.pkl belum dibuat
    dummy = DummyClassifier(strategy="prior")
    X_dummy = np.zeros((4, N_POINTS + 2))
    y_dummy = np.array(["Open", "Closed", "Drowsy", "Wink"])
    dummy.fit(X_dummy, y_dummy)
    return dummy, False


model, is_trained_model = load_or_fallback_model()


@app.get("/")
def health():
    return {
        "status": "ok",
        "trained_model_loaded": is_trained_model,
        "model_path": str(MODEL_PATH),
    }


@app.post("/predict")
async def predict_eye(file: UploadFile = File(...)):
    content = await file.read()
    features = extract_lbp_histogram(content)
    pred_label = model.predict(features)[0]

    response = {
        "label": str(pred_label),
        "using_trained_model": is_trained_model,
    }

    if hasattr(model, "predict_proba"):
        probs = model.predict_proba(features)[0]
        response["probabilities"] = {
            str(cls): float(p) for cls, p in zip(model.classes_, probs)
        }

    return response