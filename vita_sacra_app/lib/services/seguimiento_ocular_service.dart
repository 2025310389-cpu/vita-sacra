import 'dart:async';
import 'dart:math' as math;
import 'dart:typed_data';

import 'package:camera/camera.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:google_mlkit_face_detection/google_mlkit_face_detection.dart';

enum GestoSeguimiento { dobleParpadeo, asentimiento, negacion }

enum DireccionObjetivo { izquierda, derecha, arriba, abajo }

class ReconocedorGestosSeguimiento {
  static const int _muestrasCalibracion = 12;
  static const int _muestrasNeutrasRearme = 4;
  static const double _umbralNod = 14;
  static const double _umbralShake = 17;
  static const double _umbralNeutro = 7;

  final List<double> _calibracionPitch = [];
  final List<double> _calibracionYaw = [];
  double? _pitchBase;
  double? _yawBase;
  DateTime? _ojoCerradoDesde;
  DateTime? _primerParpadeo;
  DateTime? _inicioNod;
  DateTime? _inicioShake;
  int _muestrasNod = 0;
  int _muestrasNeutras = 0;
  int _muestrasShake = 0;
  int _secuenciaShake = 0;
  int? _primerSentidoShake;
  int _muestrasObjetivo = 0;
  DireccionObjetivo? _objetivoPendiente;
  DireccionObjetivo? _objetivoEmitido;
  GestoSeguimiento? _gestoPendiente;
  bool _armado = false;
  bool _ojosCerrados = false;
  DateTime? _ultimoGesto;

  bool get calibrado => _pitchBase != null && _yawBase != null;
  DireccionObjetivo? get objetivoEmitido => _objetivoEmitido;

  void reiniciar() {
    _calibracionPitch.clear();
    _calibracionYaw.clear();
    _pitchBase = null;
    _yawBase = null;
    _ojoCerradoDesde = null;
    _primerParpadeo = null;
    _inicioNod = null;
    _inicioShake = null;
    _muestrasNod = 0;
    _muestrasNeutras = 0;
    _muestrasShake = 0;
    _secuenciaShake = 0;
    _primerSentidoShake = null;
    _muestrasObjetivo = 0;
    _objetivoPendiente = null;
    _objetivoEmitido = null;
    _gestoPendiente = null;
    _armado = false;
    _ojosCerrados = false;
    _ultimoGesto = null;
  }

  void limpiarSecuencia() {
    _ojoCerradoDesde = null;
    _primerParpadeo = null;
    _inicioNod = null;
    _inicioShake = null;
    _muestrasNod = 0;
    _muestrasNeutras = 0;
    _muestrasShake = 0;
    _secuenciaShake = 0;
    _primerSentidoShake = null;
    _muestrasObjetivo = 0;
    _objetivoPendiente = null;
    _objetivoEmitido = null;
    _gestoPendiente = null;
    _armado = false;
    _ojosCerrados = false;
  }

  List<GestoSeguimiento> agregarMuestra({
    required DateTime ahora,
    required double? pitch,
    required double? yaw,
    required double? ojoIzquierdoAbierto,
    required double? ojoDerechoAbierto,
    required double? centroRostroX,
    required double? centroRostroY,
  }) {
    if (pitch == null || yaw == null) {
      limpiarSecuencia();
      return const [];
    }
    if (!calibrado) {
      _calibrar(pitch, yaw, ojoIzquierdoAbierto, ojoDerechoAbierto);
      return const [];
    }

    final deltaPitch = pitch - _pitchBase!;
    final deltaYaw = yaw - _yawBase!;
    final ojoCerrado =
        (ojoIzquierdoAbierto ?? 1) < 0.25 && (ojoDerechoAbierto ?? 1) < 0.25;
    if (ojoCerrado && !_ojosCerrados) {
      _ojoCerradoDesde = ahora;
    } else if (!ojoCerrado && _ojosCerrados) {
      final inicio = _ojoCerradoDesde;
      if (inicio != null) {
        final duracion = ahora.difference(inicio);
        if (duracion >= const Duration(milliseconds: 40) &&
            duracion <= const Duration(milliseconds: 500)) {
          _registrarParpadeo(ahora);
        }
      }
      _ojoCerradoDesde = null;
    }
    _ojosCerrados = ojoCerrado;

    final neutral =
        deltaPitch.abs() < _umbralNeutro && deltaYaw.abs() < _umbralNeutro;
    _actualizarObjetivo(_estimarObjetivo(centroRostroX, centroRostroY));
    if (neutral) {
      _muestrasNeutras++;
      _muestrasNod = 0;
      _muestrasShake = 0;
      if (_secuenciaShake == 2) {
        _gestoPendiente = GestoSeguimiento.negacion;
        _secuenciaShake = 0;
        _primerSentidoShake = null;
        _inicioShake = null;
      } else if (_inicioNod != null) {
        _gestoPendiente = GestoSeguimiento.asentimiento;
      }
      _inicioNod = null;
      if (_secuenciaShake != 1) _inicioShake = null;
      if (_muestrasNeutras >= _muestrasNeutrasRearme) _armado = true;
    } else {
      _muestrasNeutras = 0;
      _armado = false;

      if (deltaPitch.abs() >= _umbralNod) {
        _muestrasNod++;
        if (_muestrasNod >= 3) _inicioNod ??= ahora;
      } else if (_inicioNod == null) {
        _muestrasNod = 0;
      }

      if (deltaYaw.abs() >= _umbralShake) {
        _muestrasShake++;
        final sentido = deltaYaw > 0 ? 1 : -1;
        if (_inicioShake == null ||
            ahora.difference(_inicioShake!) >
                const Duration(milliseconds: 1600)) {
          _secuenciaShake = 0;
          _inicioShake = ahora;
        }
        if (_muestrasShake >= 2 &&
            (_secuenciaShake == 0 ||
                (_secuenciaShake == 1 && sentido != _primerSentidoShake))) {
          _primerSentidoShake ??= sentido;
          _secuenciaShake++;
          _muestrasShake = 0;
        }
      } else {
        _muestrasShake = 0;
      }
    }

    final gesto = _gestoPendiente;
    if (gesto != null && _enPeriodoEnfriamiento(ahora)) {
      _gestoPendiente = null;
      return const [];
    }
    if (gesto != null && _puedeEmitir(ahora)) {
      _gestoPendiente = null;
      _ultimoGesto = ahora;
      _primerParpadeo = null;
      _armado = false;
      _muestrasNeutras = 0;
      return [gesto];
    }
    return const [];
  }

  void _calibrar(
    double pitch,
    double yaw,
    double? ojoIzquierdo,
    double? ojoDerecho,
  ) {
    if ((ojoIzquierdo ?? 1) < 0.65 || (ojoDerecho ?? 1) < 0.65) {
      _calibracionPitch.clear();
      _calibracionYaw.clear();
      return;
    }
    _calibracionPitch.add(pitch);
    _calibracionYaw.add(yaw);
    if (_calibracionPitch.length > _muestrasCalibracion) {
      _calibracionPitch.removeAt(0);
      _calibracionYaw.removeAt(0);
    }
    if (_calibracionPitch.length != _muestrasCalibracion) return;
    if (_rango(_calibracionPitch) > 5 || _rango(_calibracionYaw) > 5) {
      _calibracionPitch.removeAt(0);
      _calibracionYaw.removeAt(0);
      return;
    }
    _pitchBase = _promedio(_calibracionPitch);
    _yawBase = _promedio(_calibracionYaw);
    _armado = false;
  }

  void _registrarParpadeo(DateTime ahora) {
    final primero = _primerParpadeo;
    if (primero != null &&
        ahora.difference(primero) <= const Duration(milliseconds: 1200)) {
      _gestoPendiente = GestoSeguimiento.dobleParpadeo;
      _primerParpadeo = null;
    } else {
      _primerParpadeo = ahora;
    }
  }

  bool _puedeEmitir(DateTime ahora) {
    return _armado && !_enPeriodoEnfriamiento(ahora);
  }

  bool _enPeriodoEnfriamiento(DateTime ahora) {
    final ultimo = _ultimoGesto;
    return ultimo != null &&
        ahora.difference(ultimo) < const Duration(milliseconds: 900);
  }

  DireccionObjetivo? _estimarObjetivo(double? x, double? y) {
    if (x == null || y == null) return null;
    if (x < 0.28) return DireccionObjetivo.izquierda;
    if (x > 0.72) return DireccionObjetivo.derecha;
    if (y < 0.28) return DireccionObjetivo.arriba;
    if (y > 0.72) return DireccionObjetivo.abajo;
    return null;
  }

  void _actualizarObjetivo(DireccionObjetivo? objetivo) {
    if (objetivo == null) {
      _objetivoPendiente = null;
      _objetivoEmitido = null;
      _muestrasObjetivo = 0;
      return;
    }
    if (objetivo == _objetivoEmitido) return;
    if (objetivo != _objetivoPendiente) {
      _objetivoPendiente = objetivo;
      _muestrasObjetivo = 1;
      return;
    }
    _muestrasObjetivo++;
    if (_muestrasObjetivo >= 6) _objetivoEmitido = objetivo;
  }

  double _promedio(List<double> valores) =>
      valores.reduce((a, b) => a + b) / valores.length;

  double _rango(List<double> valores) =>
      valores.reduce(math.max) - valores.reduce(math.min);
}

class SeguimientoOcularService {
  SeguimientoOcularService._();

  static final SeguimientoOcularService instance = SeguimientoOcularService._();

  final ValueNotifier<String> estado = ValueNotifier<String>(
    'Seguimiento desactivado. Cámara y gestos opcionales.',
  );
  final ValueNotifier<Offset?> posicionObjetivo = ValueNotifier<Offset?>(null);
  final ReconocedorGestosSeguimiento reconocedor =
      ReconocedorGestosSeguimiento();

  CameraController? _camera;
  FaceDetector? _detector;
  bool _procesando = false;
  bool _cerrando = false;
  bool _pausado = false;
  bool _activando = false;
  int _versionActivacion = 0;
  Future<void>? _liberacionEnCurso;
  DireccionObjetivo? _ultimoObjetivoEmitido;
  VoidCallback? onDoubleBlink;
  VoidCallback? onNodConfirm;
  VoidCallback? onShakeCancel;
  ValueChanged<DireccionObjetivo>? onTargetMove;

  bool get activo => _camera?.value.isInitialized == true && !_pausado;
  bool get pausado => _pausado;
  bool get calibrado => reconocedor.calibrado;

  Future<bool> activar() async {
    final liberacion = _liberacionEnCurso;
    if (liberacion != null) await liberacion;
    if (activo) return true;
    if (_pausado && _camera != null) return reanudar();
    if (_activando) return false;
    final version = ++_versionActivacion;
    _activando = true;
    estado.value = 'Solicitando cámara; la calibración no activa controles…';
    try {
      final cameras = await availableCameras();
      if (version != _versionActivacion) return false;
      if (cameras.isEmpty) throw CameraException('no_camera', 'Sin cámaras');
      final camera = cameras.firstWhere(
        (item) => item.lensDirection == CameraLensDirection.front,
        orElse: () => throw CameraException(
          'no_front_camera',
          'No hay una cámara frontal disponible.',
        ),
      );
      final format = defaultTargetPlatform == TargetPlatform.android
          ? ImageFormatGroup.nv21
          : ImageFormatGroup.bgra8888;
      final controller = CameraController(
        camera,
        ResolutionPreset.medium,
        enableAudio: false,
        imageFormatGroup: format,
      );
      _camera = controller;
      await controller.initialize();
      if (version != _versionActivacion) {
        await controller.dispose();
        if (identical(_camera, controller)) _camera = null;
        return false;
      }
      _detector = FaceDetector(
        options: FaceDetectorOptions(
          enableClassification: true,
          enableTracking: false,
          performanceMode: FaceDetectorMode.fast,
        ),
      );
      reconocedor.reiniciar();
      await controller.startImageStream(_procesarImagen);
      if (version != _versionActivacion) {
        await _liberarRecursos();
        return false;
      }
      _pausado = false;
      estado.value =
          'Calibrando: mira al frente con ojos abiertos y cabeza quieta. '
          'No se activará ninguna acción durante la calibración.';
      return true;
    } catch (_) {
      if (version != _versionActivacion) return false;
      await _liberarRecursos();
      _pausado = false;
      estado.value = 'No se pudo iniciar o procesar la cámara. Revisa permisos y hardware.';
      return false;
    } finally {
      _activando = false;
    }
  }

  Future<void> pausar() async {
    if (_camera == null || _pausado) return;
    try {
      if (_camera!.value.isStreamingImages) await _camera!.stopImageStream();
      _pausado = true;
      reconocedor.reiniciar();
      posicionObjetivo.value = null;
      estado.value =
          'Seguimiento pausado. La cámara no está procesando imágenes.';
    } catch (_) {
      await detener();
      estado.value = 'Seguimiento detenido tras un error al pausar la cámara.';
    }
  }

  Future<bool> reanudar() async {
    final camera = _camera;
    if (camera == null) return activar();
    try {
      if (!camera.value.isStreamingImages) {
        reconocedor.reiniciar();
        await camera.startImageStream(_procesarImagen);
      }
      _pausado = false;
      estado.value = 'Calibrando de nuevo: mira al frente con ojos abiertos y cabeza quieta.';
      return true;
    } catch (_) {
      await detener();
      estado.value = 'Seguimiento detenido por un error de cámara.';
      return false;
    }
  }

  void recalibrar() {
    if (!activo) return;
    reconocedor.reiniciar();
    _ultimoObjetivoEmitido = null;
    posicionObjetivo.value = null;
    estado.value =
        'Calibrando: mira al frente con ojos abiertos y cabeza quieta. '
        'No se activará ninguna acción durante la calibración.';
  }

  Future<void> _procesarImagen(CameraImage image) async {
    final detector = _detector;
    if (_procesando || _cerrando || detector == null || _pausado) return;
    _procesando = true;
    try {
      final Uint8List bytes;
      if (image.planes.length == 1) {
        bytes = image.planes.first.bytes;
      } else {
        final buffer = BytesBuilder(copy: false);
        for (final plane in image.planes) {
          buffer.add(plane.bytes);
        }
        bytes = buffer.takeBytes();
      }
      final format = defaultTargetPlatform == TargetPlatform.android
          ? InputImageFormat.nv21
          : InputImageFormat.bgra8888;
      final rotation =
          InputImageRotationValue.fromRawValue(
            _camera?.description.sensorOrientation ?? 0,
          ) ??
          InputImageRotation.rotation0deg;
      final input = InputImage.fromBytes(
        bytes: bytes,
        metadata: InputImageMetadata(
          size: Size(image.width.toDouble(), image.height.toDouble()),
          rotation: rotation,
          format: format,
          bytesPerRow: image.planes.first.bytesPerRow,
        ),
      );
      final faces = await detector.processImage(input);
      if (_cerrando) return;
      if (faces.isEmpty) {
        reconocedor.limpiarSecuencia();
        _ultimoObjetivoEmitido = null;
        posicionObjetivo.value = null;
        estado.value = 'Cámara activa; centra el rostro en la imagen.';
        return;
      }
      final face = faces.first;
      final pitch = face.headEulerAngleX;
      final yaw = face.headEulerAngleY;
      final x = face.boundingBox.center.dx / image.width;
      final y = face.boundingBox.center.dy / image.height;
      final antesCalibrado = reconocedor.calibrado;
      if (reconocedor.calibrado) {
        final anterior = posicionObjetivo.value;
        final nuevo = Offset(
          (1 - x).clamp(0.0, 1.0).toDouble(),
          y.clamp(0.0, 1.0).toDouble(),
        );
        posicionObjetivo.value = anterior == null
            ? nuevo
            : Offset(
                anterior.dx * 0.75 + nuevo.dx * 0.25,
                anterior.dy * 0.75 + nuevo.dy * 0.25,
              );
      } else {
        posicionObjetivo.value = null;
      }
      final gestures = reconocedor.agregarMuestra(
        ahora: DateTime.now(),
        pitch: pitch,
        yaw: yaw,
        ojoIzquierdoAbierto: face.leftEyeOpenProbability,
        ojoDerechoAbierto: face.rightEyeOpenProbability,
        centroRostroX: x,
        centroRostroY: y,
      );
      if (!antesCalibrado && reconocedor.calibrado) {
        estado.value =
            'Listo. Mueve suavemente el rostro para cambiar el objetivo; '
            'parpadea dos veces para seleccionarlo y asiente para confirmar. '
            'Niega para cancelar.';
      } else if (!reconocedor.calibrado) {
        estado.value =
            'Calibrando: mira al frente con ojos abiertos y cabeza quieta. '
            'No se activará ninguna acción.';
      } else {
        estado.value =
            'Seguimiento aproximado activo. Doble parpadeo: seleccionar; '
            'asentir: confirmar; negar: cancelar.';
      }
      final objetivo = reconocedor.objetivoEmitido;
      if (objetivo != _ultimoObjetivoEmitido) {
        _ultimoObjetivoEmitido = objetivo;
        if (objetivo != null) onTargetMove?.call(objetivo);
      }
      for (final gesture in gestures) {
        switch (gesture) {
          case GestoSeguimiento.dobleParpadeo:
            onDoubleBlink?.call();
            break;
          case GestoSeguimiento.asentimiento:
            onNodConfirm?.call();
            break;
          case GestoSeguimiento.negacion:
            onShakeCancel?.call();
            break;
        }
      }
    } catch (_) {
      await detener();
      estado.value = 'Seguimiento detenido por un error de procesamiento; no se guardó ninguna imagen.';
    } finally {
      _procesando = false;
    }
  }

  Future<void> detener() async {
    _versionActivacion++;
    await _liberarRecursos();
    _pausado = false;
    reconocedor.reiniciar();
    _ultimoObjetivoEmitido = null;
    posicionObjetivo.value = null;
    estado.value = 'Seguimiento desactivado. Cámara y gestos opcionales.';
  }

  Future<void> _liberarRecursos() async {
    final liberacion = _liberacionEnCurso;
    if (liberacion != null) {
      await liberacion;
      return;
    }
    final trabajo = _liberarRecursosInternos();
    _liberacionEnCurso = trabajo;
    try {
      await trabajo;
    } finally {
      if (identical(_liberacionEnCurso, trabajo)) {
        _liberacionEnCurso = null;
      }
    }
  }

  Future<void> _liberarRecursosInternos() async {
    _cerrando = true;
    final camera = _camera;
    final detector = _detector;
    _camera = null;
    _detector = null;
    try {
      if (camera?.value.isStreamingImages == true) {
        await camera!.stopImageStream();
      }
    } catch (_) {
      // Teardown must continue even if the native stream already failed.
    }
    try {
      await camera?.dispose();
    } catch (_) {
      // Teardown must continue so the detector is closed as well.
    }
    try {
      await detector?.close();
    } catch (_) {
      // The detector can already be closed after a platform error.
    } finally {
      _cerrando = false;
    }
  }
}
