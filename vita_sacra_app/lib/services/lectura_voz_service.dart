import 'package:flutter_tts/flutter_tts.dart';

class LecturaVozService {
  LecturaVozService._();

  static final LecturaVozService instance = LecturaVozService._();
  final FlutterTts _tts = FlutterTts();
  bool _inicializado = false;

  Future<void> _inicializar() async {
    if (_inicializado) return;
    await _tts.setLanguage('es-MX');
    await _tts.setSpeechRate(0.48);
    await _tts.setPitch(1.0);
    _inicializado = true;
  }

  Future<void> leer(String texto) async {
    final String limpio = texto.trim();
    if (limpio.isEmpty) return;
    await _inicializar();
    await _tts.stop();
    await _tts.speak(limpio);
  }

  Future<void> detener() async {
    await _tts.stop();
  }

  Future<void> dispose() async {
    await _tts.stop();
  }
}
