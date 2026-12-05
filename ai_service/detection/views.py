from rest_framework.decorators import api_view
from rest_framework.response import Response
from rest_framework import status

from .serializers import EyeImageSerializer
from .services.eye_detector import preprocess_eye_image


@api_view(['GET'])
def health_check(request):
    return Response({
        'status': 'success',
        'message': 'Eye State Detection API is running',
        'service': 'Django AI Service',
        'version': '1.0.0'
    })


@api_view(['POST'])
def predict_eye_state(request):
    serializer = EyeImageSerializer(data=request.data)

    if not serializer.is_valid():
        return Response(
            serializer.errors,
            status=status.HTTP_400_BAD_REQUEST
        )

    try:
        image_file = serializer.validated_data['image']

        image = preprocess_eye_image(image_file)

        height, width = image.shape[:2]

        return Response({
            'status': 'success',
            'message': 'Image received successfully',
            'image': {
                'width': width,
                'height': height
            },
            'prediction': None,
            'confidence': None,
            'model_status': 'not_trained'
        }, status=status.HTTP_200_OK)

    except ValueError as error:
        return Response({
            'status': 'error',
            'message': str(error)
        }, status=status.HTTP_400_BAD_REQUEST)