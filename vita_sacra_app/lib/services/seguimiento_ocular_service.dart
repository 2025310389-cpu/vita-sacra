import 'dart:async';

import 'package:camera/camera.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:google_mlkit_face_detection/google_mlkit_face_detection.dart';

class SeguimientoOcularService {
  SeguimientoOcularService._();

  static final SeguimientoOcularService instance = SeguimientoOcularService._();

  CameraController? _camera;
  FaceDetector? _detector;
  bool _procesando = false;
  bool _parpadeoAnterior = false;
  final List<DateTime> _parpadeos = [];
  VoidCallback? onDoubleBlink;
  final ValueNotifier<String> estado = ValueNotifier<String>(
    'Seguimiento ocular desactivado.',
  );

  bool get activo => _camera?.value.isInitialized == true;

  Future<bool> activar() async {
    try {
      final cameras = await availableCameras();
      final camera = cameras.cast<CameraDescription>().firstWhere(
        (camera) => camera.lensDirection == CameraLensDirection.front,
        orElse: () => cameras.first,
      );

      _camera = CameraController(
        camera,
        ResolutionPreset.medium,
        enableAudio: false,
        imageFormatGroup: ImageFormatGroup.nv21,
      );
      await _camera!.initialize();

      _detector = FaceDetector(
        options: FaceDetectorOptions(
          enableClassification: true,
          enableLandmarks: true,
          enableTracking: true,
          performanceMode: FaceDetectorMode.fast,
        ),
      );

      await _camera!.startImageStream(_procesarImagen);
      estado.value =
          'Cámara activa. Procesamiento local; parpadeo doble disponible.';
      return true;
    } catch (error) {
      estado.value =
          'No fue posible iniciar la cámara. Revisa el permiso o el hardware.';
      await detener();
      return false;
    }
  }

  Future<void> _procesarImagen(CameraImage image) async {
    if (_procesando || _detector == null) return;
    _procesando = true;

    try {
      final WriteBuffer buffer = WriteBuffer();
      for (final plane in image.planes) {
        buffer.putUint8List(plane.bytes);
      }
      final Uint8List bytes = buffer.done().buffer.asUint8List();
      final metadata = InputImageMetadata(
        size: Size(image.width.toDouble(), image.height.toDouble()),
        rotation: InputImageRotation.rotation0deg,
        format: InputImageFormat.nv21,
        bytesPerRow: image.planes.first.bytesPerRow,
      );
      final input = InputImage.fromBytes(bytes: bytes, metadata: metadata);
      final faces = await _detector!.processImage(input);

      if (faces.isEmpty) {
        estado.value = 'Cámara activa. No se detecta un rostro.';
      } else {
        final face = faces.first;
        final left = face.leftEyeOpenProbability ?? 1.0;
        final right = face.rightEyeOpenProbability ?? 1.0;
        final parpadeo = left < 0.25 && right < 0.25;

        estado.value = 'Cámara activa. Rostro detectado; procesamiento local.';

        if (parpadeo && !_parpadeoAnterior) {
          final ahora = DateTime.now();
          _parpadeos.removeWhere(
            (marca) => ahora.difference(marca).inMilliseconds > 1200,
          );
          _parpadeos.add(ahora);
          if (_parpadeos.length >= 2) {
            _parpadeos.clear();
            onDoubleBlink?.call();
          }
        }
        _parpadeoAnterior = parpadeo;
      }
    } catch (_) {
      estado.value = 'El seguimiento aproximado no pudo procesar esta imagen.';
    } finally {
      _procesando = false;
    }
  }

  Future<void> detener() async {
    if (_camera?.value.isStreamingImages == true) {
      await _camera!.stopImageStream();
    }
    await _camera?.dispose();
    _camera = null;
    await _detector?.close();
    _detector = null;
    _parpadeos.clear();
    _parpadeoAnterior = false;
    estado.value = 'Seguimiento ocular desactivado.';
  }
}
