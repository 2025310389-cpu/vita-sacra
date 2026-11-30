import 'dart:async';
import 'dart:math';

import 'package:flutter/material.dart';
import 'package:speech_to_text/speech_to_text.dart';

import '../main.dart';
import '../services/api_service.dart';
import '../services/auth_service.dart';
import '../services/secure_storage_service.dart';
import '../services/biometric_service.dart';
import '../services/comandos_voz.dart';
import '../services/seguimiento_ocular_service.dart';
import '../services/lectura_voz_service.dart';
import 'home_view.dart';
import 'recuperacion_contrasena_view.dart';
import 'registro_view.dart';

class LoginView extends StatefulWidget {
  const LoginView({super.key});

  @override
  State<LoginView> createState() => _LoginViewState();
}

class _LoginViewState extends State<LoginView> {
  final TextEditingController _correoController = TextEditingController();
  final TextEditingController _contrasenaController = TextEditingController();
  final FocusNode _correoFocusNode = FocusNode();
  final FocusNode _contrasenaFocusNode = FocusNode();
  final FocusNode _recuperacionFocusNode = FocusNode();
  final FocusNode _entrarFocusNode = FocusNode();
  final FocusNode _registroFocusNode = FocusNode();

  final AuthService _authService = AuthService();

  bool _mostrarContrasena = false;
  bool _cargando = false;
  bool _biometriaDisponible = false;
  bool _permitirContrasena = false;
  bool _mostrandoOpciones = false;
  bool _seguimientoOcular = false;
  bool _objetivoGestualSeleccionado = false;
  bool _dictadoActivo = false;
  bool _deteniendoDictado = false;
  bool _modoDictadoContenido = false;
  String _estadoDictado = 'Micrófono detenido.';
  final SpeechToText _speechToText = SpeechToText();

  String? _mensajeErrorGeneral;
  Timer? _timerErrorGeneral;

  final List<String> _frasesPool = [
    'Un espacio para cultivar la sabiduría y el orden.',
    'Nos alegra verte otra vez por aquí.',
    'Conecta de nuevo con tu comunidad y tus recursos.',
    'La constancia es el cimiento de todo gran proyecto.',
  ];

  late final String _fraseBienvenida =
      _frasesPool[Random().nextInt(_frasesPool.length)];

  @override
  void initState() {
    super.initState();
    _cargarDatosIniciales();
    SeguimientoOcularService.instance.estado.addListener(
      _actualizarEstadoOcular,
    );
  }

  Future<void> _cargarDatosIniciales() async {
    try {
      final String? correoGuardado = await SecureStorageService.obtenerCorreo();
      final bool biometriaActiva =
          await SecureStorageService.esBiometriaHabilitada();
      final bool soportaBiometria = await BiometricService.puedeAutenticarse();
      final String? credencial =
          await SecureStorageService.obtenerCredencialBiometrica();

      if (!mounted) return;

      if (correoGuardado != null && correoGuardado.isNotEmpty) {
        _correoController.text = correoGuardado;
      }

      debugPrint('Correo guardado: $correoGuardado');
      debugPrint('Biometria activa: $biometriaActiva');
      debugPrint('Soporta biometria: $soportaBiometria');
      debugPrint('Credencial: ${credencial != null && credencial.isNotEmpty}');

      setState(() {
        _biometriaDisponible =
            biometriaActiva &&
            soportaBiometria &&
            credencial != null &&
            credencial.isNotEmpty;
      });

      debugPrint('Biometria activada: $biometriaActiva');
      debugPrint('Biometria disponible: $soportaBiometria');
      debugPrint('Credencial biometrica disponible: ${credencial != null}');
    } catch (error) {
      debugPrint('Error al cargar datos iniciales: $error');
    }
  }

  String? _validarCorreoTexto(String correo) {
    if (correo.trim().isEmpty) {
      return 'El campo de correo electrónico no puede estar vacío.';
    }

    if (!correo.contains('@')) {
      return 'El correo electrónico está incompleto (falta el símbolo "@").';
    }

    final List<String> partes = correo.trim().split('@');

    if (partes.length > 2 || partes[0].isEmpty) {
      return 'El nombre de usuario antes del "@" no es válido.';
    }

    if (partes[1].isEmpty || !partes[1].contains('.')) {
      return 'El dominio del correo está incompleto o le falta un punto (ej. .com).';
    }

    final RegExp expresion = RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$');

    if (!expresion.hasMatch(correo.trim())) {
      return 'El correo electrónico contiene caracteres no permitidos.';
    }

    return null;
  }

  String? _validarContrasenaTexto(String contrasena) {
    if (contrasena.isEmpty) {
      return 'La contraseña no puede estar vacía.';
    }

    if (contrasena.length < 6) {
      return 'La contraseña es muy corta (mínimo 6 caracteres).';
    }

    return null;
  }

  void _mostrarErrorGeneral(String mensaje) {
    if (!mounted) return;

    _timerErrorGeneral?.cancel();

    setState(() {
      _mensajeErrorGeneral = mensaje;
    });

    _timerErrorGeneral = Timer(const Duration(seconds: 6), () {
      if (mounted) {
        setState(() {
          _mensajeErrorGeneral = null;
        });
      }
    });
  }

  Future<void> _ofrecerActivarBiometria() async {
    final bool yaActivada = await SecureStorageService.esBiometriaHabilitada();
    final String? credencialGuardada =
        await SecureStorageService.obtenerCredencialBiometrica();

    if (!mounted) return;

    if (yaActivada &&
        credencialGuardada != null &&
        credencialGuardada.isNotEmpty) {
      return;
    }

    if (yaActivada &&
        (credencialGuardada == null || credencialGuardada.isEmpty)) {
      await SecureStorageService.guardarBiometriaHabilitada(false);
      if (!mounted) return;
    }

    final bool? activar = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (context) {
        return AlertDialog(
          title: const Text('Activar acceso biometrico'),
          content: const Text(
            '¿Deseas utilizar tu huella digital para ingresar '
            'a Vita Sacra en tus proximos accesos?',
          ),
          actions: [
            TextButton(
              onPressed: () {
                Navigator.pop(context, false);
              },
              child: const Text('Ahora no'),
            ),
            ElevatedButton(
              onPressed: () {
                Navigator.pop(context, true);
              },
              child: const Text('Activar'),
            ),
          ],
        );
      },
    );

    if (!mounted) return;

    if (activar != true) {
      await SecureStorageService.guardarBiometriaHabilitada(false);
      return;
    }

    try {
      final bool soportaBiometria = await BiometricService.puedeAutenticarse();

      if (!mounted) return;

      if (!soportaBiometria) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text(
              'No se detecto una huella registrada. '
              'Configura la biometria en tu dispositivo.',
            ),
          ),
        );
        return;
      }

      final bool autenticado = await BiometricService.autenticarUsuario(
        mensaje: 'Confirma tu identidad para activar la biometria',
      );

      if (!mounted) return;

      if (!autenticado) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('No se pudo activar el acceso biometrico.'),
          ),
        );
        return;
      }

      final String idDispositivo =
          await SecureStorageService.obtenerIdDispositivo();

      debugPrint('Registrando dispositivo biometrico...');

      final String credencial = await _authService.registrarBiometria(
        idDispositivo: idDispositivo,
      );

      debugPrint('Credencial recibida correctamente.');

      await SecureStorageService.guardarCredencialBiometrica(credencial);

      final String? credencialVerificada =
          await SecureStorageService.obtenerCredencialBiometrica();

      if (credencialVerificada == null || credencialVerificada.isEmpty) {
        throw const ApiException(
          'No fue posible guardar la credencial biometrica.',
        );
      }

      await SecureStorageService.guardarBiometriaHabilitada(true);

      if (!mounted) return;

      setState(() {
        _biometriaDisponible = true;
      });

      debugPrint('Registro biometrico completado.');
      debugPrint('Biometria disponible: $_biometriaDisponible');

      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Acceso biometrico habilitado correctamente.'),
        ),
      );
    } catch (error) {
      await SecureStorageService.guardarBiometriaHabilitada(false);

      debugPrint('Error al activar biometria: $error');

      if (!mounted) return;

      setState(() {
        _biometriaDisponible = false;
      });

      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text('Ocurrio un error al registrar la biometria: $error'),
        ),
      );
    }
  }

  Future<void> _alternarDictado() async {
    if (_dictadoActivo) {
      _deteniendoDictado = true;
      await _speechToText.stop();
      if (!mounted) return;
      setState(() {
        _dictadoActivo = false;
        _modoDictadoContenido = false;
        _estadoDictado = 'Micrófono detenido.';
      });
      _deteniendoDictado = false;
      return;
    }
    if (VitaSacraApp.of(context)?.comandosVozHabilitados != true) {
      _mostrarErrorGeneral(
        'Activa primero los comandos de voz en Configuración.',
      );
      return;
    }

    final bool disponible = await _speechToText.initialize(
      onError: (error) {
        if (!mounted) return;
        setState(() {
          _dictadoActivo = false;
          _modoDictadoContenido = false;
          _estadoDictado = 'Error de reconocimiento: ${error.errorMsg}';
        });
      },
      onStatus: (status) {
        if (!mounted || status == 'listening') return;
        if (_dictadoActivo && !_deteniendoDictado) {
          setState(
            () => _estadoDictado = 'Escucha activa; reanudando reconocimiento…',
          );
          Future<void>.delayed(
            const Duration(milliseconds: 250),
            _reanudarEscuchaDictado,
          );
          return;
        }
        setState(() {
          _dictadoActivo = false;
          _modoDictadoContenido = false;
          if (status == 'done' || status == 'notListening') {
            _estadoDictado =
                'Escucha detenida. Toca el micrófono para reanudar.';
          }
        });
      },
    );
    if (!disponible || !mounted) {
      _mostrarErrorGeneral(
        'El reconocimiento de voz no está disponible en este dispositivo.',
      );
      return;
    }

    _escucharDictado();
    if (!mounted) return;
    setState(() {
      _dictadoActivo = true;
      _modoDictadoContenido = false;
      _estadoDictado = 'Escuchando comandos. Di “correo”, “contraseña”, “dictar” o “cancelar”.';
    });
  }

  void _escucharDictado() {
    _speechToText.listen(
      listenOptions: SpeechListenOptions(
        cancelOnError: true,
        partialResults: true,
        localeId: 'es_MX',
        listenFor: const Duration(minutes: 2),
        pauseFor: const Duration(seconds: 8),
      ),
      onResult: (resultado) {
        if (mounted && resultado.finalResult) {
          _procesarComandoDictado(resultado.recognizedWords);
        }
      },
    );
  }

  void _reanudarEscuchaDictado() {
    if (!mounted || !_dictadoActivo || _deteniendoDictado) return;
    _escucharDictado();
  }

  Future<void> _detenerDictado() async {
    _deteniendoDictado = true;
    await _speechToText.stop();
    if (!mounted) return;
    setState(() {
      _dictadoActivo = false;
      _modoDictadoContenido = false;
      _estadoDictado = 'Micrófono detenido.';
    });
    _deteniendoDictado = false;
  }

  void _procesarComandoDictado(String frase) {
    final comando = AnalizadorComandosVoz.analizar(frase);
    if (comando.tipo == TipoComandoVoz.detener ||
        comando.tipo == TipoComandoVoz.cancelar) {
      _detenerDictado();
      setState(() {
        _dictadoActivo = false;
        _modoDictadoContenido = false;
        _estadoDictado = 'Dictado y micrófono detenidos.';
      });
      return;
    }
    if (comando.tipo == TipoComandoVoz.seleccionarCampo) {
      _modoDictadoContenido = false;
      if (comando.destino == 'correo') {
        _correoFocusNode.requestFocus();
      } else if (comando.destino == 'contrasena' &&
          (!_biometriaDisponible || _permitirContrasena)) {
        _contrasenaFocusNode.requestFocus();
      } else {
        _mostrarErrorGeneral('Ese campo no está disponible en este momento.');
        return;
      }
      setState(() {
        _estadoDictado =
            'Campo ${comando.destino} seleccionado. Di “dictar” para empezar.';
      });
      return;
    }
    if (comando.tipo == TipoComandoVoz.iniciarDictado) {
      if (!_correoFocusNode.hasFocus && !_contrasenaFocusNode.hasFocus) {
        _mostrarErrorGeneral(
          'Selecciona el campo “correo” o “contraseña” antes de dictar.',
        );
        return;
      }
      setState(() {
        _modoDictadoContenido = true;
        _estadoDictado = 'Dictando en el campo seleccionado. Di “detener dictado” para terminar.';
      });
      return;
    }
    if (comando.tipo == TipoComandoVoz.seleccionarApartado) {
      _mostrarErrorGeneral(
        'Inicia sesión para abrir el apartado ${comando.destino}.',
      );
      return;
    }
    if (_modoDictadoContenido && frase.trim().isNotEmpty) {
      final controller = _contrasenaFocusNode.hasFocus
          ? _contrasenaController
          : _correoController;
      final selection = controller.selection;
      final start = selection.isValid
          ? selection.start
          : controller.text.length;
      final end = selection.isValid ? selection.end : controller.text.length;
      final text = frase.trim();
      final inserted = controller.text.replaceRange(start, end, text);
      controller.value = TextEditingValue(
        text: inserted,
        selection: TextSelection.collapsed(offset: start + text.length),
      );
      setState(
        () => _estadoDictado = 'Texto dictado. Revisa antes de continuar.',
      );
      return;
    }
    setState(() => _estadoDictado = 'Comando no reconocido.');
  }

  void _actualizarEstadoOcular() {
    if (!mounted) return;
    final seguimiento = SeguimientoOcularService.instance;
    setState(() {
      _seguimientoOcular = seguimiento.activo;
      if (!seguimiento.activo || !seguimiento.calibrado) {
        _objetivoGestualSeleccionado = false;
      }
    });
  }

  Future<void> _activarSeguimientoOcular() async {
    final seguimiento = SeguimientoOcularService.instance;
    if (seguimiento.activo || seguimiento.pausado) {
      await seguimiento.detener();
      if (!mounted) return;
      setState(() => _seguimientoOcular = false);
      return;
    }

    final bool? aceptado = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Consentimiento para cámara y gestos'),
        content: const Text(
          'La cámara frontal se usa solo en este dispositivo para estimar la '
          'posición del rostro, los parpadeos y movimientos de cabeza. Las '
          'imágenes y estimaciones son temporales: no se guardan ni transmiten. '
          'Es una aproximación de cámara, no un control ocular preciso ni una '
          'herramienta clínica. Puedes pausarla o desactivarla cuando quieras.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: const Text('Cancelar'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: const Text('Aceptar y activar'),
          ),
        ],
      ),
    );

    if (aceptado != true || !mounted) return;

    seguimiento.onDoubleBlink = () {
      if (!mounted) return;
      setState(() => _objetivoGestualSeleccionado = true);
    };
    seguimiento.onNodConfirm = _confirmarObjetivoGestual;
    seguimiento.onShakeCancel = _cancelarObjetivoGestual;
    seguimiento.onTargetMove = (direccion) {
      if (!mounted) return;
      setState(() => _objetivoGestualSeleccionado = false);
      final scope = FocusScope.of(context);
      if (direccion == DireccionObjetivo.derecha ||
          direccion == DireccionObjetivo.abajo) {
        scope.nextFocus();
      } else {
        scope.previousFocus();
      }
    };
    final bool activo = await seguimiento.activar();
    if (!mounted) return;
    setState(() => _seguimientoOcular = activo);
  }

  Future<void> _establecerPreferenciaGestos(bool habilitados) async {
    await VitaSacraApp.of(context)?.cambiarGestosHabilitados(habilitados);
    if (!habilitados) await SeguimientoOcularService.instance.detener();
    if (mounted) setState(() {});
  }

  Future<void> _establecerPreferenciaVoz(bool habilitada) async {
    await VitaSacraApp.of(context)?.cambiarComandosVoz(habilitada);
    if (!habilitada && _dictadoActivo) {
      _deteniendoDictado = true;
      await _speechToText.stop();
      if (mounted) {
        setState(() {
          _dictadoActivo = false;
          _modoDictadoContenido = false;
          _estadoDictado = 'Comandos de voz desactivados.';
        });
      }
      _deteniendoDictado = false;
    }
  }

  void _confirmarObjetivoGestual() {
    if (!mounted || !_objetivoGestualSeleccionado) return;
    setState(() => _objetivoGestualSeleccionado = false);
    if (_correoFocusNode.hasFocus) {
      _contrasenaFocusNode.requestFocus();
    } else if (_contrasenaFocusNode.hasFocus || _entrarFocusNode.hasFocus) {
      _iniciarSesion();
    } else if (_recuperacionFocusNode.hasFocus) {
      _abrirRecuperacion();
    } else if (_registroFocusNode.hasFocus) {
      _abrirRegistro();
    }
  }

  Future<void> _cancelarObjetivoGestual() async {
    if (!mounted) return;
    setState(() => _objetivoGestualSeleccionado = false);
    final hayDatos =
        _correoController.text.isNotEmpty ||
        _contrasenaController.text.isNotEmpty;
    if (!hayDatos) {
      FocusScope.of(context).unfocus();
      return;
    }
    final confirmar = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (dialogContext) => AlertDialog(
        title: const Text('¿Descartar los datos del formulario?'),
        content: const Text(
          'El gesto de negar cancela el objetivo actual. Para evitar perder '
          'datos por error, confirma antes de borrar el correo y la contraseña '
          'que has escrito.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: const Text('Conservar datos'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: const Text('Descartar y cancelar'),
          ),
        ],
      ),
    );
    if (!mounted || confirmar != true) return;
    _correoController.clear();
    _contrasenaController.clear();
    _correoFocusNode.requestFocus();
  }

  Future<void> _alternarPausaSeguimiento() async {
    final seguimiento = SeguimientoOcularService.instance;
    if (seguimiento.pausado) {
      await seguimiento.reanudar();
    } else {
      await seguimiento.pausar();
    }
    if (mounted) setState(() {});
  }

  Future<void> _iniciarSesion() async {
    if (_cargando) return;
    final app = VitaSacraApp.of(context);
    final navigator = Navigator.of(context);

    setState(() {
      _mensajeErrorGeneral = null;
    });

    final String correoText = _correoController.text;
    final String contrasenaText = _contrasenaController.text;

    final String? errorC = _validarCorreoTexto(correoText);

    if (errorC != null) {
      _mostrarErrorGeneral(errorC);
      return;
    }

    final String? errorP = _validarContrasenaTexto(contrasenaText);

    if (errorP != null) {
      _mostrarErrorGeneral(errorP);
      return;
    }

    FocusScope.of(context).unfocus();

    setState(() {
      _cargando = true;
    });

    try {
      await _authService.iniciarSesion(
        correo: correoText.trim(),
        contrasena: contrasenaText,
      );

      final bool sesionValida = await _authService.sesionValida();

      if (!sesionValida) {
        throw const ApiException(
          'No fue posible verificar la sesión activa en el servidor.',
        );
      }

      await SecureStorageService.guardarCorreo(correoText.trim());

      if (!mounted) return;

      setState(() {
        _permitirContrasena = false;
      });

      await _ofrecerActivarBiometria();

      if (!mounted) return;

      await app?.cambiarUsuarioPreferencias(correoText.trim().toLowerCase());
      navigator.pushAndRemoveUntil(
        MaterialPageRoute(builder: (context) => const HomeView()),
        (route) => false,
      );
    } on ApiException catch (error) {
      if (!mounted) return;

      final String msg = error.mensaje.toLowerCase();

      if (msg.contains('credenciales') ||
          msg.contains('incorrect') ||
          msg.contains('password') ||
          msg.contains('contraseña')) {
        _mostrarErrorGeneral('Correo o contraseña incorrectos.');
      } else {
        _mostrarErrorGeneral(error.mensaje);
      }
    } catch (error) {
      debugPrint('Error al iniciar sesion: $error');

      if (!mounted) return;

      _mostrarErrorGeneral(
        'El servidor no responde o no hay conexión con FastAPI.',
      );
    } finally {
      if (mounted) {
        setState(() {
          _cargando = false;
        });
      }
    }
  }

  Future<void> _intentarAccesoBiometrico() async {
    if (_cargando) return;
    final app = VitaSacraApp.of(context);
    final navigator = Navigator.of(context);

    final String? correoGuardado = await SecureStorageService.obtenerCorreo();

    if (!mounted) return;

    if (correoGuardado == null || correoGuardado.isEmpty) {
      _mostrarErrorGeneral('Inicia sesión con tu contraseña para continuar.');
      return;
    }

    setState(() {
      _cargando = true;
      _mensajeErrorGeneral = null;
    });

    try {
      final bool autenticado = await BiometricService.autenticarUsuario(
        mensaje: 'Usa tu huella para acceder a Vita Sacra',
      );

      if (!autenticado) {
        if (!mounted) return;

        setState(() {
          _permitirContrasena = true;
        });

        _mostrarErrorGeneral(
          'Autenticación cancelada. Puedes escribir tu contraseña.',
        );
        return;
      }

      final String? credencial =
          await SecureStorageService.obtenerCredencialBiometrica();
      final String idDispositivo =
          await SecureStorageService.obtenerIdDispositivo();

      if (credencial == null || credencial.isEmpty) {
        throw const ApiException(
          'No se encontro una credencial biometrica registrada.',
        );
      }

      await _authService.iniciarSesionBiometrica(
        correo: correoGuardado,
        idDispositivo: idDispositivo,
        credencial: credencial,
      );

      final bool sesionValida = await _authService.sesionValida();

      if (!sesionValida) {
        throw const ApiException(
          'El servidor no pudo validar la nueva sesion.',
        );
      }

      if (!mounted) return;

      await app?.cambiarUsuarioPreferencias(
        correoGuardado.trim().toLowerCase(),
      );
      navigator.pushAndRemoveUntil(
        MaterialPageRoute(builder: (context) => const HomeView()),
        (route) => false,
      );
    } on ApiException catch (error) {
      debugPrint('Error de autenticacion biometrica: ${error.mensaje}');

      if (!mounted) return;

      setState(() {
        _permitirContrasena = true;
      });

      _mostrarErrorGeneral(
        'No fue posible validar la huella. '
        'Inicia sesión con tu contraseña.',
      );
    } catch (error) {
      debugPrint('Error en acceso biometrico: $error');

      if (!mounted) return;

      setState(() {
        _permitirContrasena = true;
      });

      _mostrarErrorGeneral(
        'No fue posible validar el acceso. '
        'Inicia sesión con tu contraseña.',
      );
    } finally {
      if (mounted) {
        setState(() {
          _cargando = false;
        });
      }
    }
  }

  void _mostrarOpcionesAcceso() {
    if (_mostrandoOpciones || _cargando) return;

    _mostrandoOpciones = true;

    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (context) {
        return Padding(
          padding: const EdgeInsets.all(24.0),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 40,
                height: 4,
                decoration: BoxDecoration(
                  color: Colors.grey[300],
                  borderRadius: BorderRadius.circular(2),
                ),
              ),
              const SizedBox(height: 20),
              const Text(
                'Opciones de acceso',
                style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
              ),
              const SizedBox(height: 10),
              const Text(
                'Selecciona como deseas ingresar a Vita Sacra.',
                textAlign: TextAlign.center,
                style: TextStyle(fontSize: 14, color: Colors.grey),
              ),
              const SizedBox(height: 24),
              if (_biometriaDisponible)
                ListTile(
                  leading: const CircleAvatar(
                    backgroundColor: Color(0xFFE8F0FE),
                    child: Icon(Icons.fingerprint, color: Colors.blue),
                  ),
                  title: const Text(
                    'Ingresar con huella digital',
                    style: TextStyle(fontWeight: FontWeight.w600),
                  ),
                  subtitle: const Text(
                    'Utilizar el sensor biometrico del dispositivo.',
                  ),
                  onTap: () {
                    Navigator.pop(context);
                    _intentarAccesoBiometrico();
                  },
                ),
              const Divider(),
              ListTile(
                leading: const CircleAvatar(
                  backgroundColor: Color(0xFFF1F3F4),
                  child: Icon(Icons.keyboard, color: Colors.black87),
                ),
                title: const Text(
                  'Ingresar con contraseña',
                  style: TextStyle(fontWeight: FontWeight.w600),
                ),
                subtitle: const Text('Escribir tu contraseña habitual.'),
                onTap: () {
                  Navigator.pop(context);

                  setState(() {
                    _permitirContrasena = true;
                  });

                  WidgetsBinding.instance.addPostFrameCallback((_) {
                    if (mounted) {
                      FocusScope.of(context).requestFocus(_contrasenaFocusNode);
                    }
                  });
                },
              ),
              const SizedBox(height: 10),
            ],
          ),
        );
      },
    ).whenComplete(() {
      _mostrandoOpciones = false;
    });
  }

  Future<void> _abrirRecuperacion() async {
    if (_cargando) return;

    final String? mensaje = await Navigator.push<String>(
      context,
      MaterialPageRoute<String>(
        builder: (context) => RecuperacionContrasenaView(
          correoInicial: _correoController.text.trim(),
        ),
      ),
    );

    if (!mounted) return;

    if (mensaje != null && mensaje.isNotEmpty) {
      _contrasenaController.clear();

      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(mensaje), behavior: SnackBarBehavior.floating),
      );
    }
  }

  Future<void> _abrirRegistro() async {
    if (_cargando) return;

    final String? mensaje = await Navigator.push<String>(
      context,
      MaterialPageRoute(builder: (context) => const RegistroView()),
    );

    if (!mounted) return;

    if (mensaje != null && mensaje.isNotEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(mensaje), behavior: SnackBarBehavior.floating),
      );
    }
  }

  @override
  void dispose() {
    _timerErrorGeneral?.cancel();
    _deteniendoDictado = true;
    SeguimientoOcularService.instance.estado.removeListener(
      _actualizarEstadoOcular,
    );
    SeguimientoOcularService.instance.onDoubleBlink = null;
    SeguimientoOcularService.instance.onNodConfirm = null;
    SeguimientoOcularService.instance.onShakeCancel = null;
    SeguimientoOcularService.instance.onTargetMove = null;
    SeguimientoOcularService.instance.detener();
    _speechToText.stop();
    _correoController.dispose();
    _contrasenaController.dispose();
    _correoFocusNode.dispose();
    _contrasenaFocusNode.dispose();
    _recuperacionFocusNode.dispose();
    _entrarFocusNode.dispose();
    _registroFocusNode.dispose();
    _authService.cerrarServicio();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final ColorScheme colores = Theme.of(context).colorScheme;

    return Scaffold(
      backgroundColor: colores.surface,
      body: Stack(
        fit: StackFit.expand,
        children: [
          SafeArea(
            child: Center(
              child: SingleChildScrollView(
                padding: const EdgeInsets.symmetric(
                  horizontal: 24.0,
                  vertical: 20.0,
                ),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 400),
                  child: AutofillGroup(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        const SizedBox(height: 10),
                        Text(
                          'Iniciar sesión',
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            fontSize: 28,
                            fontWeight: FontWeight.bold,
                            color: colores.primary,
                          ),
                        ),
                        const SizedBox(height: 6),
                        Text(
                          _fraseBienvenida,
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            fontSize: 14,
                            color: colores.onSurfaceVariant,
                            height: 1.3,
                          ),
                        ),
                        const SizedBox(height: 24),
                        Center(
                          child: Semantics(
                            label: 'Logotipo de Vita Sacra',
                            image: true,
                            child: Image.asset(
                              'assets/images/vita_sacra_logo.png',
                              width: 330,
                              height: 165,
                              fit: BoxFit.contain,
                            ),
                          ),
                        ),
                        const SizedBox(height: 6),
                        Text(
                          'v1.0.0 — Arca',
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            fontSize: 13,
                            letterSpacing: 1.1,
                            color: colores.onSurfaceVariant.withValues(
                              alpha: 0.8,
                            ),
                          ),
                        ),
                        const SizedBox(height: 28),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 12),
                          decoration: BoxDecoration(
                            color: colores.surfaceContainerLow,
                            borderRadius: BorderRadius.circular(16),
                            border: Border.all(color: colores.outlineVariant),
                          ),
                          child: Column(
                            children: [
                              SwitchListTile(
                                contentPadding: EdgeInsets.zero,
                                title: const Text('Lectura en voz alta'),
                                subtitle: const Text(
                                  'Lee controles y mensajes al activar esta opción.',
                                ),
                                value:
                                    VitaSacraApp.of(context)?.lecturaVoz ??
                                    false,
                                onChanged: (valor) async {
                                  await VitaSacraApp.of(context)
                                      ?.cambiarLecturaVoz(valor);
                                  if (!valor) {
                                    await LecturaVozService.instance.detener();
                                  }
                                },
                              ),
                              const Divider(height: 1),
                              SwitchListTile(
                                contentPadding: EdgeInsets.zero,
                                title: const Text('Comandos y dictado por voz'),
                                subtitle: Text(
                                  _dictadoActivo ? _estadoDictado : 'Preferencia guardada; el micrófono solo se inicia al tocar el botón.',
                                ),
                                value:
                                    VitaSacraApp.of(context)
                                        ?.comandosVozHabilitados ??
                                    false,
                                onChanged: _establecerPreferenciaVoz,
                              ),
                              if (VitaSacraApp.of(context)
                                      ?.comandosVozHabilitados ==
                                  true)
                                Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    TextButton.icon(
                                      onPressed: _alternarDictado,
                                      icon: Icon(
                                        _dictadoActivo
                                            ? Icons.mic_off
                                            : Icons.mic_none_outlined,
                                      ),
                                      label: Text(
                                        _dictadoActivo
                                            ? 'Detener micrófono'
                                            : 'Iniciar comandos de voz',
                                      ),
                                    ),
                                    const Padding(
                                      padding: EdgeInsets.only(bottom: 8),
                                      child: Text(
                                        'Di “correo” o “contraseña”, luego “dictar”. '
                                        'Di “detener dictado” o “cancelar” para parar. '
                                        'La app no guarda audio; el reconocimiento usa el servicio de voz del dispositivo.',
                                        style: TextStyle(fontSize: 12),
                                      ),
                                    ),
                                  ],
                                ),
                              const Divider(height: 1),
                              SwitchListTile(
                                contentPadding: EdgeInsets.zero,
                                title: const Text(
                                  'Habilitar controles de cámara por gesto',
                                ),
                                subtitle: Text(
                                  _objetivoGestualSeleccionado
                                      ? 'Objetivo seleccionado. Asiente para confirmar.'
                                      : SeguimientoOcularService
                                            .instance
                                            .estado
                                            .value,
                                ),
                                value:
                                    VitaSacraApp.of(context)
                                        ?.gestosHabilitados ??
                                    false,
                                onChanged: _establecerPreferenciaGestos,
                              ),
                              if (VitaSacraApp.of(context)?.gestosHabilitados ==
                                  true)
                                Padding(
                                  padding: const EdgeInsets.only(bottom: 8),
                                  child: Wrap(
                                    spacing: 8,
                                    runSpacing: 4,
                                    children: [
                                      FilledButton.tonalIcon(
                                        onPressed: _activarSeguimientoOcular,
                                        icon: Icon(
                                          _seguimientoOcular ||
                                                  SeguimientoOcularService
                                                      .instance
                                                      .pausado
                                              ? Icons.stop
                                              : Icons.videocam_outlined,
                                        ),
                                        label: Text(
                                          _seguimientoOcular ||
                                                  SeguimientoOcularService
                                                      .instance
                                                      .pausado
                                              ? 'Desactivar cámara'
                                              : 'Activar cámara en esta sesión',
                                        ),
                                      ),
                                      if (_seguimientoOcular ||
                                          SeguimientoOcularService
                                              .instance
                                              .pausado) ...[
                                        TextButton.icon(
                                          onPressed: _alternarPausaSeguimiento,
                                          icon: Icon(
                                            SeguimientoOcularService
                                                    .instance
                                                    .pausado
                                                ? Icons.play_arrow
                                                : Icons.pause,
                                          ),
                                          label: Text(
                                            SeguimientoOcularService
                                                    .instance
                                                    .pausado
                                                ? 'Reanudar'
                                                : 'Pausar',
                                          ),
                                        ),
                                        TextButton.icon(
                                          onPressed: SeguimientoOcularService
                                              .instance
                                              .recalibrar,
                                          icon: const Icon(
                                            Icons.center_focus_strong,
                                          ),
                                          label: const Text('Recalibrar'),
                                        ),
                                      ],
                                    ],
                                  ),
                                ),
                              const Padding(
                                padding: EdgeInsets.only(top: 4, bottom: 12),
                                child: Text(
                                  'La cámara solo inicia tras activarla manualmente y aceptar el consentimiento. '
                                  'Es una estimación local, no control ocular preciso ni herramienta clínica. '
                                  'Rostro: mover objetivo; doble parpadeo: seleccionar; asentir: confirmar; '
                                  'negar: cancelar.',
                                  style: TextStyle(fontSize: 12),
                                ),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 20),
                        if (_mensajeErrorGeneral != null) ...[
                          Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 14,
                              vertical: 12,
                            ),
                            decoration: BoxDecoration(
                              color: Colors.white,
                              borderRadius: BorderRadius.circular(12),
                              border: Border.all(
                                color: colores.error,
                                width: 1.2,
                              ),
                              boxShadow: [
                                BoxShadow(
                                  color: colores.error.withValues(alpha: 0.08),
                                  blurRadius: 6,
                                  offset: const Offset(0, 2),
                                ),
                              ],
                            ),
                            child: Row(
                              children: [
                                Icon(
                                  Icons.error_outline,
                                  color: colores.error,
                                  size: 20,
                                ),
                                const SizedBox(width: 10),
                                Expanded(
                                  child: Text(
                                    _mensajeErrorGeneral!,
                                    style: TextStyle(
                                      color: colores.error,
                                      fontSize: 13,
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(height: 16),
                        ],
                        TextFormField(
                          controller: _correoController,
                          focusNode: _correoFocusNode,
                          enabled: !_cargando,
                          keyboardType: TextInputType.emailAddress,
                          textInputAction: TextInputAction.next,
                          autofillHints: const [
                            AutofillHints.email,
                            AutofillHints.username,
                          ],
                          onChanged: (_) {
                            if (_mensajeErrorGeneral != null) {
                              setState(() {
                                _mensajeErrorGeneral = null;
                              });
                            }
                          },
                          decoration: const InputDecoration(
                            labelText: 'Correo electrónico',
                            hintText: 'correo@ejemplo.com',
                            prefixIcon: Icon(Icons.email_outlined),
                          ),
                        ),
                        const SizedBox(height: 22),
                        TextFormField(
                          controller: _contrasenaController,
                          focusNode: _contrasenaFocusNode,
                          enabled: !_cargando,
                          readOnly:
                              _biometriaDisponible && !_permitirContrasena,
                          obscureText: !_mostrarContrasena,
                          textInputAction: TextInputAction.done,
                          autofillHints: const [AutofillHints.password],
                          onTap: () {
                            if (_biometriaDisponible &&
                                !_permitirContrasena &&
                                !_cargando) {
                              FocusScope.of(context).unfocus();
                              _mostrarOpcionesAcceso();
                            }
                          },
                          onChanged: (_) {
                            if (_mensajeErrorGeneral != null) {
                              setState(() {
                                _mensajeErrorGeneral = null;
                              });
                            }
                          },
                          onFieldSubmitted: (_) {
                            if (!_cargando) {
                              _iniciarSesion();
                            }
                          },
                          decoration: InputDecoration(
                            labelText: 'Contraseña',
                            prefixIcon: const Icon(Icons.lock_outline),
                            suffixIcon: IconButton(
                              onPressed: _cargando
                                  ? null
                                  : () {
                                      setState(() {
                                        _mostrarContrasena =
                                            !_mostrarContrasena;
                                      });
                                    },
                              icon: Icon(
                                _mostrarContrasena
                                    ? Icons.visibility_off
                                    : Icons.visibility,
                              ),
                            ),
                          ),
                        ),
                        Align(
                          alignment: Alignment.centerRight,
                          child: TextButton(
                            focusNode: _recuperacionFocusNode,
                            onPressed: _cargando ? null : _abrirRecuperacion,
                            child: const Text('¿Olvidaste tu contraseña?'),
                          ),
                        ),
                        const SizedBox(height: 12),
                        SizedBox(
                          height: 52,
                          child: ElevatedButton(
                            focusNode: _entrarFocusNode,
                            onPressed: _cargando ? null : _iniciarSesion,
                            child: _cargando
                                ? const SizedBox(
                                    width: 24,
                                    height: 24,
                                    child: CircularProgressIndicator(
                                      strokeWidth: 2,
                                      color: Colors.white,
                                    ),
                                  )
                                : const Text(
                                    'Entrar',
                                    style: TextStyle(
                                      fontSize: 16,
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                          ),
                        ),
                        const SizedBox(height: 24),
                        Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Text(
                              '¿No tienes una cuenta?',
                              style: TextStyle(
                                color: colores.onSurfaceVariant,
                                fontSize: 14,
                              ),
                            ),
                            TextButton(
                              focusNode: _registroFocusNode,
                              onPressed: _cargando ? null : _abrirRegistro,
                              style: TextButton.styleFrom(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 8,
                                ),
                              ),
                              child: const Text(
                                'Regístrate',
                                style: TextStyle(fontWeight: FontWeight.bold),
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
          ValueListenableBuilder<Offset?>(
            valueListenable: SeguimientoOcularService.instance.posicionObjetivo,
            builder: (context, posicion, _) {
              if (posicion == null ||
                  !SeguimientoOcularService.instance.activo) {
                return const SizedBox.shrink();
              }
              final size = MediaQuery.sizeOf(context);
              final left = (posicion.dx * size.width - 12)
                  .clamp(0.0, size.width - 24)
                  .toDouble();
              final top = (posicion.dy * size.height - 12)
                  .clamp(0.0, size.height - 24)
                  .toDouble();
              return Positioned(
                left: left,
                top: top,
                child: IgnorePointer(
                  child: Semantics(
                    label: 'Objetivo aproximado de cámara',
                    child: Container(
                      width: 24,
                      height: 24,
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        color: Theme.of(context).colorScheme.primaryContainer,
                        border: Border.all(
                          color: Theme.of(context).colorScheme.primary,
                          width: 2,
                        ),
                        boxShadow: const [
                          BoxShadow(color: Colors.black26, blurRadius: 4),
                        ],
                      ),
                      child: Center(
                        child: Container(
                          width: 6,
                          height: 6,
                          decoration: BoxDecoration(
                            shape: BoxShape.circle,
                            color: Theme.of(context).colorScheme.primary,
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
              );
            },
          ),
        ],
      ),
    );
  }
}
