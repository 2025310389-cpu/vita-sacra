import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:vita_sacra_app/main.dart';
import 'package:vita_sacra_app/config/app_theme.dart';
import 'package:vita_sacra_app/views/detalle_publicacion_view.dart';

void main() {
  testWidgets('Verificar inicio de Vita Sacra', (WidgetTester tester) async {
    // Construir la aplicación principal.
    await tester.pumpWidget(const VitaSacraApp());

    // Comprobar que existe un widget MaterialApp.
    expect(find.byType(MaterialApp), findsOneWidget);
  });

  test('El tema daltonico usa una paleta distinta', () {
    final ThemeData claro = AppTheme.temaDaltonicoClaro();
    final ThemeData normal = AppTheme.temaClaro;

    expect(claro.colorScheme.primary, isNot(normal.colorScheme.primary));
    expect(claro.colorScheme.brightness, Brightness.light);
  });

  test('El tema de alto contraste conserva señales de alto contraste', () {
    final ThemeData claro = AppTheme.temaClaroAltoContraste;
    final ThemeData oscuro = AppTheme.temaOscuroAltoContraste;

    expect(claro.colorScheme.onSurface, const Color(0xFF000000));
    expect(oscuro.colorScheme.onSurface, const Color(0xFFFFFFFF));
  });

  test('Una valoración seleccionada llena las estrellas progresivas', () {
    expect(estrellaSeleccionada(1, 3), isTrue);
    expect(estrellaSeleccionada(2, 3), isTrue);
    expect(estrellaSeleccionada(3, 3), isTrue);
    expect(estrellaSeleccionada(4, 3), isFalse);
    expect(estrellaSeleccionada(5, null), isFalse);
  });
}
