from django.urls import path
from . import views

urlpatterns = [
    path(
        'health/',
        views.health_check,
        name='health-check'
    ),

    path(
        'predict/',
        views.predict_eye_state_api,
        name='predict-eye-state'
    ),

    path(
        'history/',
        views.DetectionHistoryListView.as_view(),
        name='detection-history'
    ),

    path(
        'history/<int:pk>/',
        views.DetectionHistoryDetailView.as_view(),
        name='detection-history-detail'
    ),
]