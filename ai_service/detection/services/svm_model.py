import joblib

from pathlib import Path
from django.conf import settings


MODEL_PATH = (
    Path(settings.BASE_DIR)
    / "models"
    / "eye_state_svm.pkl"
)


def load_svm_model():

    if not MODEL_PATH.exists():
        return None

    return joblib.load(MODEL_PATH)


def predict_eye_state(features):

    model = load_svm_model()

    if model is None:
        raise FileNotFoundError(
            "Model SVM belum tersedia. "
            "Silakan lakukan training terlebih dahulu."
        )

    prediction = model.predict([features])[0]

    probabilities = {}

    confidence = None

    if hasattr(model, "predict_proba"):

        probability_values = model.predict_proba(
            [features]
        )[0]

        probabilities = {
            str(label): float(probability)
            for label, probability in zip(
                model.classes_,
                probability_values
            )
        }

        confidence = float(max(probability_values))

    return prediction, confidence, probabilities