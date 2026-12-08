from rest_framework import generics, status
from rest_framework.decorators import api_view
from rest_framework.response import Response
from django.core.files.base import ContentFile

from .models import DetectionHistory
from .serializers import (
    EyeImageSerializer,
    DetectionHistorySerializer
)

from .services.eye_detector import preprocess_eye_image
from .services.lbp_extractor import extract_lbp_features
from .services.svm_model import predict_eye_state


@api_view(['GET'])
def health_check(request):
    return Response({
        'status': 'success',
        'message': 'Eye State Detection API is running',
        'service': 'Django AI Service',
        'version': '1.0.0',
        'algorithm': 'LBP + SVM'
    })


@api_view(['POST'])
def predict_eye_state_api(request):
    serializer = EyeImageSerializer(data=request.data)

    if not serializer.is_valid():
        return Response(
            serializer.errors,
            status=status.HTTP_400_BAD_REQUEST
        )

    try:
        image_file = serializer.validated_data['image']

        # Preprocessing gambar
        processed_image = preprocess_eye_image(image_file)

        height, width = processed_image.shape[:2]

        # Ekstraksi fitur LBP
        features = extract_lbp_features(processed_image)

        # Prediksi menggunakan model SVM
        prediction, confidence, probabilities = predict_eye_state(
            features
        )

        # Riwayat hanya disimpan jika diminta secara eksplisit
        save_history = (
            str(request.data.get('save_history', '')).lower()
            in ['true', '1', 'yes']
        )

        history_id = None

        if save_history:
            image_file.seek(0)

            history = DetectionHistory.objects.create(
                image=ContentFile(
                    image_file.read(),
                    name=image_file.name
                ),
                prediction=str(prediction),
                confidence=confidence,
                algorithm='LBP + SVM'
            )

            history_id = history.id

        return Response({
            'status': 'success',
            'message': 'Prediction completed successfully',
            'history_id': history_id,
            'image': {
                'width': width,
                'height': height
            },
            'label': str(prediction),
            'prediction': str(prediction),
            'confidence': confidence,
            'probabilities': probabilities,
            'algorithm': 'LBP + SVM',
            'model_status': 'loaded'
        }, status=status.HTTP_200_OK)

    except FileNotFoundError as error:
        return Response({
            'status': 'error',
            'message': str(error),
            'model_status': 'not_trained'
        }, status=status.HTTP_503_SERVICE_UNAVAILABLE)

    except ValueError as error:
        return Response({
            'status': 'error',
            'message': str(error)
        }, status=status.HTTP_400_BAD_REQUEST)


class DetectionHistoryListView(generics.ListAPIView):
    queryset = DetectionHistory.objects.all()
    serializer_class = DetectionHistorySerializer


class DetectionHistoryDetailView(generics.RetrieveDestroyAPIView):
    queryset = DetectionHistory.objects.all()
    serializer_class = DetectionHistorySerializer