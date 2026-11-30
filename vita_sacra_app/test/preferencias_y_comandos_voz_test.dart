import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:vita_sacra_app/main.dart';
import 'package:vita_sacra_app/services/comandos_voz.dart';

void main() {
  group('AnalizadorComandosVoz', () {
    test('reconoce apartados, campos y dictado explícito', () {
      expect(
        AnalizadorComandosVoz.analizar('Ir a categorías').destino,
        'categorias',
      );
      expect(
        AnalizadorComandosVoz.analizar('apartado configuración').destino,
        'configuracion',
      );
      expect(
        AnalizadorComandosVoz.analizar('campo contraseña').destino,
        'contrasena',
      );
      expect(
        AnalizadorComandosVoz.analizar('dictar').tipo,
        TipoComandoVoz.iniciarDictado,
      );
    });

    test('detener y cancelar no se interpretan como contenido dictado', () {
      expect(
        AnalizadorComandosVoz.analizar('detener dictado').tipo,
        TipoComandoVoz.detener,
      );
      expect(
        AnalizadorComandosVoz.analizar('cancelar').tipo,
        TipoComandoVoz.cancelar,
      );
      expect(
        AnalizadorComandosVoz.analizar('frase sin comando').tipo,
        TipoComandoVoz.desconocido,
      );
    });
  });

  testWidgets('las preferencias de accesibilidad se aíslan por cuenta', (
    tester,
  ) async {
    SharedPreferences.setMockInitialValues({});
    final preferencias = await SharedPreferences.getInstance();
    await tester.pumpWidget(VitaSacraApp(preferencias: preferencias));

    final context = tester.element(find.text('Preparando Vita Sacra...'));
    final app = VitaSacraApp.of(context)!;

    await app.cambiarUsuarioPreferencias('ana@example.test');
    await app.cambiarComandosVoz(true);
    await app.cambiarGestosHabilitados(true);
    await app.cambiarLecturaVoz(true);
    await app.cambiarTema(ThemeMode.dark);
    await app.cambiarTamanoTexto(1.35);
    await app.cambiarAltoContraste(true);
    await app.cambiarTemaDaltonico(true);

    await app.cambiarUsuarioPreferencias(null);
    expect(app.comandosVozHabilitados, isFalse);
    expect(app.gestosHabilitados, isFalse);
    expect(app.lecturaVoz, isFalse);

    await app.cambiarComandosVoz(true);
    await app.cambiarUsuarioPreferencias('luis@example.test');
    expect(app.comandosVozHabilitados, isTrue);
    expect(app.gestosHabilitados, isFalse);

    await app.cambiarUsuarioPreferencias('ana@example.test');
    expect(app.comandosVozHabilitados, isTrue);
    expect(app.gestosHabilitados, isTrue);
    expect(app.lecturaVoz, isTrue);
    expect(app.temaActual, ThemeMode.dark);
    expect(app.factorTexto, 1.35);
    expect(app.altoContraste, isTrue);
    expect(app.temaDaltonico, isTrue);

    await app.cambiarUsuarioPreferencias(null);
    await app.cambiarComandosVoz(false);
    await app.cambiarUsuarioPreferencias('ana@example.test');
    expect(app.comandosVozHabilitados, isTrue);
  });

  testWidgets('las preferencias parciales no heredan datos del invitado', (
    tester,
  ) async {
    SharedPreferences.setMockInitialValues({});
    final preferencias = await SharedPreferences.getInstance();
    await tester.pumpWidget(VitaSacraApp(preferencias: preferencias));

    final context = tester.element(find.text('Preparando Vita Sacra...'));
    final app = VitaSacraApp.of(context)!;
    await app.cambiarUsuarioPreferencias('ana@example.test');

    final claveGestos = preferencias.getKeys().singleWhere(
      (clave) => clave.startsWith('vita_sacra_gestos_'),
    );
    final sufijoUsuario = claveGestos.substring('vita_sacra_gestos'.length);
    for (final clave in preferencias
        .getKeys()
        .where(
          (clave) =>
              clave.endsWith(sufijoUsuario) && clave != claveGestos,
        )
        .toList()) {
      await preferencias.remove(clave);
    }
    await preferencias.setBool(claveGestos, true);

    await app.cambiarUsuarioPreferencias(null);
    await app.cambiarTemaDaltonico(true);
    await app.cambiarComandosVoz(true);
    await app.cambiarUsuarioPreferencias('ana@example.test');

    expect(app.gestosHabilitados, isTrue);
    expect(app.temaDaltonico, isFalse);
    expect(app.comandosVozHabilitados, isFalse);
  });
}
