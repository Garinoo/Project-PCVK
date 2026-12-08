from django.db import models


class DetectionHistory(models.Model):

    STATUS_CHOICES = [
        ('close_look', 'Close Look'),
        ('forward_look', 'Forward Look'),
        ('left_look', 'Left Look'),
        ('right_look', 'Right Look'),
    ]

    image = models.ImageField(
        upload_to='detection_images/'
    )

    prediction = models.CharField(
        max_length=20,
        choices=STATUS_CHOICES,
        null=True,
        blank=True
    )

    confidence = models.FloatField(
        null=True,
        blank=True
    )

    algorithm = models.CharField(
        max_length=50,
        default='LBP + SVM'
    )

    created_at = models.DateTimeField(
        auto_now_add=True
    )

    class Meta:
        db_table = 'detection_history'
        ordering = ['-created_at']

    def __str__(self):
        return f"{self.prediction or 'Pending'} - {self.created_at}"