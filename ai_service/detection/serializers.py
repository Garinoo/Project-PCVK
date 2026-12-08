from rest_framework import serializers
from .models import DetectionHistory


class EyeImageSerializer(serializers.Serializer):

    image = serializers.ImageField(required=True)

    def validate_image(self, value):
        if value.size > 5 * 1024 * 1024:
            raise serializers.ValidationError(
                "Ukuran gambar maksimal 5 MB."
            )

        return value


class DetectionHistorySerializer(serializers.ModelSerializer):

    class Meta:
        model = DetectionHistory

        fields = [
            'id',
            'image',
            'prediction',
            'confidence',
            'algorithm',
            'created_at'
        ]

        read_only_fields = [
            'id',
            'prediction',
            'confidence',
            'algorithm',
            'created_at'
        ]