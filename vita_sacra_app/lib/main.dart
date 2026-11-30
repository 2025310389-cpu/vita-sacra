import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'config/app_theme.dart';
import 'views/splash_view.dart';

const String _claveTemaPreferido = 'vita_sacra_theme_mode';
const String _claveTemaDaltonico = 'vita_sacra_theme_daltonico';
const String _claveAltoContraste = 'vita_sacra_alto_contraste';
const String _claveTamanoTexto = 'vita_sacra_tamano_texto';
const String _claveLecturaVoz = 'vita_sacra_lectura_voz';

// Punto de entrada de la aplicacion.
Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  final SharedPreferences preferencias = await SharedPreferences.getInstance();

  runApp(VitaSacraApp(preferencias: preferencias));
}

// Widget principal de Vita Sacra.
class VitaSacraApp extends StatefulWidget {
  const VitaSacraApp({super.key, this.preferencias});

  final SharedPreferences? preferencias;

  // Obtener el estado principal de la aplicacion.
  static VitaSacraAppState? of(BuildContext context) {
    return context.findAncestorStateOfType<VitaSacraAppState>();
  }

  @override
  State<VitaSacraApp> createState() => VitaSacraAppState();
}

// Estado principal de la aplicacion.
class VitaSacraAppState extends State<VitaSacraApp> {
  late ThemeMode _temaActual;
  bool _temaDaltonico = false;
  bool _altoContraste = false;
  double _factorTexto = 1.0;
  bool _lecturaVoz = false;

  // Consultar el tema seleccionado.
  ThemeMode get temaActual => _temaActual;
  bool get temaDaltonico => _temaDaltonico;
  bool get altoContraste => _altoContraste;
  double get factorTexto => _factorTexto;
  bool get lecturaVoz => _lecturaVoz;

  @override
  void initState() {
    super.initState();
    _temaActual = _leerTemaGuardado();
    _temaDaltonico = widget.preferencias?.getBool(_claveTemaDaltonico) ?? false;
    _altoContraste = widget.preferencias?.getBool(_claveAltoContraste) ?? false;
    _factorTexto = widget.preferencias?.getDouble(_claveTamanoTexto) ?? 1.0;
    _lecturaVoz = widget.preferencias?.getBool(_claveLecturaVoz) ?? false;
  }

  ThemeMode _leerTemaGuardado() {
    final String? temaGuardado = widget.preferencias?.getString(
      _claveTemaPreferido,
    );

    switch (temaGuardado) {
      case 'light':
        return ThemeMode.light;
      case 'dark':
        return ThemeMode.dark;
      case 'system':
      default:
        return ThemeMode.system;
    }
  }

  // Cambiar y guardar el tema de toda la aplicacion.
  Future<void> cambiarTema(ThemeMode tema) async {
    if (_temaActual == tema) {
      return;
    }

    final SharedPreferences? preferencias = widget.preferencias;

    if (preferencias != null) {
      final bool guardado = await preferencias.setString(
        _claveTemaPreferido,
        tema.name,
      );

      if (!guardado) {
        throw StateError('No fue posible guardar la preferencia del tema.');
      }
    }

    if (!mounted) {
      return;
    }

    setState(() {
      _temaActual = tema;
    });
  }

  Future<void> cambiarTemaDaltonico(bool activo) async {
    await widget.preferencias?.setBool(_claveTemaDaltonico, activo);
    if (!mounted) return;
    setState(() => _temaDaltonico = activo);
  }

  Future<void> cambiarAltoContraste(bool activo) async {
    await widget.preferencias?.setBool(_claveAltoContraste, activo);
    if (!mounted) return;
    setState(() => _altoContraste = activo);
  }

  Future<void> cambiarTamanoTexto(double factor) async {
    await widget.preferencias?.setDouble(_claveTamanoTexto, factor);
    if (!mounted) return;
    setState(() => _factorTexto = factor);
  }

  Future<void> cambiarLecturaVoz(bool activa) async {
    await widget.preferencias?.setBool(_claveLecturaVoz, activa);
    if (!mounted) return;
    setState(() => _lecturaVoz = activa);
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Vita Sacra',
      debugShowCheckedModeBanner: false,
      theme: _temaDaltonico
          ? AppTheme.temaDaltonicoClaro(altoContraste: _altoContraste)
          : (_altoContraste
                ? AppTheme.temaClaroAltoContraste
                : AppTheme.temaClaro),
      darkTheme: _temaDaltonico
          ? AppTheme.temaDaltonicoOscuro(altoContraste: _altoContraste)
          : (_altoContraste
                ? AppTheme.temaOscuroAltoContraste
                : AppTheme.temaOscuro),
      themeMode: _temaActual,
      builder: (context, child) {
        return MediaQuery(
          data: MediaQuery.of(context)
              .copyWith(textScaler: TextScaler.linear(_factorTexto)),
          child: child ?? const SizedBox.shrink(),
        );
      },
      home: const SplashView(),
    );
  }
}
