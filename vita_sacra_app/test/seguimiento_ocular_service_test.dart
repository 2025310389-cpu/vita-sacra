import 'package:flutter_test/flutter_test.dart';
import 'package:vita_sacra_app/services/seguimiento_ocular_service.dart';

void main() {
  group('ReconocedorGestosSeguimiento', () {
    late ReconocedorGestosSeguimiento reconocedor;
    late DateTime ahora;

    setUp(() {
      reconocedor = ReconocedorGestosSeguimiento();
      ahora = DateTime(2026, 11, 30);
    });

    List<GestoSeguimiento> muestra({
      double pitch = 0,
      double yaw = 0,
      double ojoIzquierdo = 0.9,
      double ojoDerecho = 0.9,
      double x = 0.5,
      double y = 0.5,
      int milisegundos = 40,
    }) {
      ahora = ahora.add(Duration(milliseconds: milisegundos));
      return reconocedor.agregarMuestra(
        ahora: ahora,
        pitch: pitch,
        yaw: yaw,
        ojoIzquierdoAbierto: ojoIzquierdo,
        ojoDerechoAbierto: ojoDerecho,
        centroRostroX: x,
        centroRostroY: y,
      );
    }

    void calibrar() {
      for (var i = 0; i < 12; i++) {
        muestra();
      }
      expect(reconocedor.calibrado, isTrue);
    }

    List<GestoSeguimiento> cerrarYReabrir() {
      muestra(ojoIzquierdo: 0.1, ojoDerecho: 0.1, milisegundos: 100);
      return muestra();
    }

    test('calibración no emite gestos y exige estabilidad neutral', () {
      for (var i = 0; i < 11; i++) {
        expect(muestra(ojoIzquierdo: 0.1, ojoDerecho: 0.1), isEmpty);
        expect(reconocedor.calibrado, isFalse);
      }
      muestra();
      expect(reconocedor.calibrado, isFalse);
      for (var i = 0; i < 12; i++) {
        muestra();
      }
      expect(reconocedor.calibrado, isTrue);
    });

    test('dos parpadeos completos dentro de la ventana seleccionan', () {
      calibrar();
      for (var i = 0; i < 5; i++) {
        muestra();
      }
      expect(cerrarYReabrir(), isEmpty);
      expect(cerrarYReabrir(), [GestoSeguimiento.dobleParpadeo]);
    });

    test(
      'perder el rostro no completa una secuencia de parpadeo interrumpida',
      () {
        calibrar();
        for (var i = 0; i < 5; i++) {
          muestra();
        }
        expect(cerrarYReabrir(), isEmpty);
        ahora = ahora.add(const Duration(milliseconds: 100));
        expect(
          reconocedor.agregarMuestra(
            ahora: ahora,
            pitch: null,
            yaw: null,
            ojoIzquierdoAbierto: 0.9,
            ojoDerechoAbierto: 0.9,
            centroRostroX: null,
            centroRostroY: null,
          ),
          isEmpty,
        );
        for (var i = 0; i < 5; i++) {
          muestra();
        }
        expect(cerrarYReabrir(), isEmpty);
      },
    );

    test('asentir requiere movimiento deliberado y regreso a neutral', () {
      calibrar();
      for (var i = 0; i < 5; i++) {
        muestra();
      }
      muestra(pitch: 18);
      muestra(pitch: 18);
      muestra(pitch: 18);
      muestra();
      for (var i = 0; i < 2; i++) {
        muestra();
      }
      final gestos = <GestoSeguimiento>[];
      for (var i = 0; i < 5; i++) {
        ahora = ahora.add(const Duration(milliseconds: 40));
        gestos.addAll(
          reconocedor.agregarMuestra(
            ahora: ahora,
            pitch: 0,
            yaw: 0,
            ojoIzquierdoAbierto: 0.9,
            ojoDerechoAbierto: 0.9,
            centroRostroX: 0.5,
            centroRostroY: 0.5,
          ),
        );
      }
      expect(gestos, [GestoSeguimiento.asentimiento]);
    });

    test('negar requiere oscilación de cabeza y regreso neutral', () {
      calibrar();
      for (var i = 0; i < 5; i++) {
        muestra();
      }
      muestra(yaw: 20);
      muestra(yaw: 20);
      muestra(yaw: -20);
      muestra(yaw: -20);
      final gestos = <GestoSeguimiento>[];
      for (var i = 0; i < 5; i++) {
        ahora = ahora.add(const Duration(milliseconds: 40));
        gestos.addAll(
          reconocedor.agregarMuestra(
            ahora: ahora,
            pitch: 0,
            yaw: 0,
            ojoIzquierdoAbierto: 0.9,
            ojoDerechoAbierto: 0.9,
            centroRostroX: 0.5,
            centroRostroY: 0.5,
          ),
        );
      }
      expect(gestos, [GestoSeguimiento.negacion]);
    });

    test('el objetivo cambia solo tras seis muestras estables', () {
      calibrar();
      for (var i = 0; i < 5; i++) {
        muestra(x: 0.1);
        expect(reconocedor.objetivoEmitido, isNull);
      }
      muestra(x: 0.1);
      expect(reconocedor.objetivoEmitido, DireccionObjetivo.izquierda);
      muestra();
      expect(reconocedor.objetivoEmitido, isNull);
    });

    test('el enfriamiento descarta gestos repetidos y no los retrasa', () {
      calibrar();
      for (var i = 0; i < 5; i++) {
        muestra();
      }

      List<GestoSeguimiento> asentir() {
        final gestos = <GestoSeguimiento>[];
        for (var i = 0; i < 3; i++) {
          gestos.addAll(muestra(pitch: 18));
        }
        for (var i = 0; i < 5; i++) {
          gestos.addAll(muestra());
        }
        return gestos;
      }

      expect(asentir(), [GestoSeguimiento.asentimiento]);
      expect(asentir(), isEmpty);
      for (var i = 0; i < 20; i++) {
        expect(muestra(), isEmpty);
      }
    });
  });
}
