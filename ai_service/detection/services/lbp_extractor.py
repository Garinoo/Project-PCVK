import numpy as np
from skimage.feature import local_binary_pattern


def extract_lbp_features(image):

    if image is None:
        raise ValueError("Gambar tidak boleh kosong.")

    radius = 1
    points = 8 * radius
    n_bins = points + 2

    lbp = local_binary_pattern(
        image,
        P=points,
        R=radius,
        method="uniform"
    )

    histogram, _ = np.histogram(
        lbp.ravel(),
        bins=np.arange(0, n_bins + 1),
        range=(0, n_bins)
    )

    histogram = histogram.astype("float32")
    histogram /= histogram.sum() + 1e-7

    return histogram