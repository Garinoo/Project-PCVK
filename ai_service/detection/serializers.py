from rest_framework import serializers


class EyeImageSerializer(serializers.Serializer):
    image = serializers.ImageField(required=True)

    def validate_image(self, value):
        if value.size > 5 * 1024 * 1024:
            raise serializers.ValidationError(
                "Ukuran gambar maksimal 5 MB."
            )

        return value