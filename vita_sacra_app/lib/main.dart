import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'config/app_theme.dart';
import 'views/splash_view.dart';

const String _claveTemaPreferido = 'vita_sacra_theme_mode';
const String _claveTemaDaltonico = 'vita_sacra_theme_daltonico';
const String _claveAltoContraste = 'vita_sacra_alto_contraste';
const String _claveTamanoTexto = 'vita_sacra_tamano_texto';
const String _claveLecturaVoz = 'vita_sacra_lectura_voz';
const String _claveComandosVoz = 'vita_sacra_comandos_voz';
const String _claveGestos = 'vita_sacra_gestos';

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
  bool _comandosVozHabilitados = false;
  bool _gestosHabilitados = false;
  String? _usuarioPreferenciasId;

  // Consultar el tema seleccionado.
  ThemeMode get temaActual => _temaActual;
  bool get temaDaltonico => _temaDaltonico;
  bool get altoContraste => _altoContraste;
  double get factorTexto => _factorTexto;
  bool get lecturaVoz => _lecturaVoz;
  bool get comandosVozHabilitados => _comandosVozHabilitados;
  bool get gestosHabilitados => _gestosHabilitados;

  @override
  void initState() {
    super.initState();
    _temaActual = _leerTemaGuardado();
    _temaDaltonico = widget.preferencias?.getBool(_claveTemaDaltonico) ?? false;
    _altoContraste = widget.preferencias?.getBool(_claveAltoContraste) ?? false;
    _factorTexto = widget.preferencias?.getDouble(_claveTamanoTexto) ?? 1.0;
    _lecturaVoz = widget.preferencias?.getBool(_claveLecturaVoz) ?? false;
    _comandosVozHabilitados =
        widget.preferencias?.getBool(_claveComandosVoz) ?? false;
    _gestosHabilitados = widget.preferencias?.getBool(_claveGestos) ?? false;
  }

  String _claveUsuario(String clave, String usuario) =>
      '${clave}_${_identificadorPreferencias(usuario)}';

  String _identificadorPreferencias(String usuario) {
    var hash = 0xcbf29ce484222325;
    for (final unidad in usuario.trim().toLowerCase().codeUnits) {
      hash = ((hash ^ unidad) * 0x100000001b3) & 0xFFFFFFFFFFFFFFFF;
    }
    return hash.toRadixString(16);
  }

  Future<void> cambiarUsuarioPreferencias(String? usuario) async {
    final identidad = usuario?.trim().toLowerCase();
    final nuevaIdentidad = identidad == null || identidad.isEmpty
        ? null
        : identidad;
    if (_usuarioPreferenciasId == nuevaIdentidad) return;

    final preferencias = widget.preferencias;
    if (nuevaIdentidad == null) {
      final tema = preferencias?.getString(_claveTemaPreferido);
      if (!mounted) return;
      setState(() {
        _usuarioPreferenciasId = null;
        _temaActual = tema == 'light'
            ? ThemeMode.light
            : tema == 'dark'
            ? ThemeMode.dark
            : ThemeMode.system;
        _temaDaltonico = preferencias?.getBool(_claveTemaDaltonico) ?? false;
        _altoContraste = preferencias?.getBool(_claveAltoContraste) ?? false;
        _factorTexto = preferencias?.getDouble(_claveTamanoTexto) ?? 1.0;
        _lecturaVoz = preferencias?.getBool(_claveLecturaVoz) ?? false;
        _comandosVozHabilitados =
            preferencias?.getBool(_claveComandosVoz) ?? false;
        _gestosHabilitados = preferencias?.getBool(_claveGestos) ?? false;
      });
      return;
    }

    final puedeMigrarPreferenciasInvitado = _usuarioPreferenciasId == null;
    final guestTheme = _temaActual.name;
    final guestDaltonico = _temaDaltonico;
    final guestContraste = _altoContraste;
    final guestTexto = _factorTexto;
    final guestLectura = _lecturaVoz;
    final guestComandos = _comandosVozHabilitados;
    final guestGestos = _gestosHabilitados;
    String clave(String key) => _claveUsuario(key, nuevaIdentidad);
    const clavesPreferencias = [
      _claveTemaPreferido,
      _claveTemaDaltonico,
      _claveAltoContraste,
      _claveTamanoTexto,
      _claveLecturaVoz,
      _claveComandosVoz,
      _claveGestos,
    ];
    final tienePreferencias = clavesPreferencias.any(
      (key) => preferencias?.containsKey(clave(key)) == true,
    );
    final copiarPreferenciasInvitado =
        puedeMigrarPreferenciasInvitado && !tienePreferencias;

    if (preferencias != null && copiarPreferenciasInvitado) {
      await preferencias.setString(clave(_claveTemaPreferido), guestTheme);
      await preferencias.setBool(clave(_claveTemaDaltonico), guestDaltonico);
      await preferencias.setBool(clave(_claveAltoContraste), guestContraste);
      await preferencias.setDouble(clave(_claveTamanoTexto), guestTexto);
      await preferencias.setBool(clave(_claveLecturaVoz), guestLectura);
      await preferencias.setBool(clave(_claveComandosVoz), guestComandos);
      await preferencias.setBool(clave(_claveGestos), guestGestos);
    }

    if (!mounted) return;
    setState(() {
      _usuarioPreferenciasId = nuevaIdentidad;
      final tema =
          preferencias?.getString(clave(_claveTemaPreferido)) ??
          (copiarPreferenciasInvitado ? guestTheme : null);
      _temaActual = tema == 'light'
          ? ThemeMode.light
          : tema == 'dark'
          ? ThemeMode.dark
          : ThemeMode.system;
      _temaDaltonico =
          preferencias?.getBool(clave(_claveTemaDaltonico)) ??
          (copiarPreferenciasInvitado ? guestDaltonico : false);
      _altoContraste =
          preferencias?.getBool(clave(_claveAltoContraste)) ??
          (copiarPreferenciasInvitado ? guestContraste : false);
      _factorTexto =
          preferencias?.getDouble(clave(_claveTamanoTexto)) ??
          (copiarPreferenciasInvitado ? guestTexto : 1.0);
      _lecturaVoz =
          preferencias?.getBool(clave(_claveLecturaVoz)) ??
          (copiarPreferenciasInvitado ? guestLectura : false);
      _comandosVozHabilitados =
          preferencias?.getBool(clave(_claveComandosVoz)) ??
          (copiarPreferenciasInvitado ? guestComandos : false);
      _gestosHabilitados =
          preferencias?.getBool(clave(_claveGestos)) ??
          (copiarPreferenciasInvitado ? guestGestos : false);
    });
  }

  String _claveActual(String clave) {
    final usuario = _usuarioPreferenciasId;
    return usuario == null ? clave : _claveUsuario(clave, usuario);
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
        _claveActual(_claveTemaPreferido),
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
    await widget.preferencias?.setBool(
      _claveActual(_claveTemaDaltonico),
      activo,
    );
    if (!mounted) return;
    setState(() => _temaDaltonico = activo);
  }

  Future<void> cambiarAltoContraste(bool activo) async {
    await widget.preferencias?.setBool(
      _claveActual(_claveAltoContraste),
      activo,
    );
    if (!mounted) return;
    setState(() => _altoContraste = activo);
  }

  Future<void> cambiarTamanoTexto(double factor) async {
    await widget.preferencias?.setDouble(
      _claveActual(_claveTamanoTexto),
      factor,
    );
    if (!mounted) return;
    setState(() => _factorTexto = factor);
  }

  Future<void> cambiarLecturaVoz(bool activa) async {
    await widget.preferencias?.setBool(_claveActual(_claveLecturaVoz), activa);
    if (!mounted) return;
    setState(() => _lecturaVoz = activa);
  }

  Future<void> cambiarComandosVoz(bool activos) async {
    await widget.preferencias?.setBool(
      _claveActual(_claveComandosVoz),
      activos,
    );
    if (!mounted) return;
    setState(() => _comandosVozHabilitados = activos);
  }

  Future<void> cambiarGestosHabilitados(bool activos) async {
    await widget.preferencias?.setBool(_claveActual(_claveGestos), activos);
    if (!mounted) return;
    setState(() => _gestosHabilitados = activos);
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
