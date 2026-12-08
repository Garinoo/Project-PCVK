import cv2
import numpy as np


def preprocess_eye_image(image_file):

    image_bytes = image_file.read()

    image_array = np.frombuffer(
        image_bytes,
        dtype=np.uint8
    )

    image = cv2.imdecode(
        image_array,
        cv2.IMREAD_COLOR
    )

    if image is None:
        raise ValueError("Gambar tidak dapat dibaca.")

    gray_image = cv2.cvtColor(
        image,
        cv2.COLOR_BGR2GRAY
    )

    resized_image = cv2.resize(
        gray_image,
        (64, 64)
    )

    return resized_image