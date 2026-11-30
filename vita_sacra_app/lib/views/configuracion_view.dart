import 'package:flutter/material.dart';

import '../main.dart';
import '../services/auth_service.dart';
import '../services/lectura_voz_service.dart';
import '../services/seguimiento_ocular_service.dart';
import 'cambiar_contrasena_view.dart';
import 'informacion_cuenta_view.dart';
import 'intereses_view.dart';
import 'solicitud_rol_view.dart';

class ConfiguracionView extends StatefulWidget {
  const ConfiguracionView({super.key});

  @override
  State<ConfiguracionView> createState() => _ConfiguracionViewState();
}

class _ConfiguracionViewState extends State<ConfiguracionView> {
  final AuthService _authService = AuthService();

  bool _cargando = true;
  bool _sesionIniciada = false;
  bool _objetivoGestualSeleccionado = false;

  @override
  void initState() {
    super.initState();
    _verificarSesion();
    SeguimientoOcularService.instance.estado.addListener(
      _actualizarSeguimiento,
    );
  }

  void _actualizarSeguimiento() {
    if (!mounted) return;
    final seguimiento = SeguimientoOcularService.instance;
    setState(() {
      if (!seguimiento.activo || !seguimiento.calibrado) {
        _objetivoGestualSeleccionado = false;
      }
    });
  }

  Future<void> _verificarSesion() async {
    try {
      final bool tieneToken = await _authService.tieneToken();
      if (!mounted) return;

      setState(() {
        _sesionIniciada = tieneToken;
        _cargando = false;
      });
    } catch (error) {
      if (!mounted) return;

      setState(() {
        _sesionIniciada = false;
        _cargando = false;
      });
    }
  }

  ThemeMode _obtenerTemaActual() {
    return VitaSacraApp.of(context)?.temaActual ?? ThemeMode.system;
  }

  Future<void> _cambiarTema(ThemeMode tema) async {
    final VitaSacraAppState? aplicacion = VitaSacraApp.of(context);
    if (aplicacion == null) return;

    try {
      await aplicacion.cambiarTema(tema);
    } catch (error) {
      if (!mounted) return;
      _mostrarMensaje('No fue posible guardar la preferencia del tema.');
    }
  }

  Future<void> _activarSeguimientoOcular() async {
    final seguimiento = SeguimientoOcularService.instance;
    if (seguimiento.activo || seguimiento.pausado) {
      await seguimiento.detener();
      if (mounted) setState(() {});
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

    if (aceptado != true) return;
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
    seguimiento.onDoubleBlink = () {
      if (!mounted) return;
      if (FocusManager.instance.primaryFocus?.context == null) {
        seguimiento.estado.value =
            'No hay un control enfocado. Mueve el rostro para cambiar el objetivo.';
        return;
      }
      setState(() => _objetivoGestualSeleccionado = true);
      seguimiento.estado.value =
          'Objetivo seleccionado. Asiente para confirmar o niega para cancelar.';
    };
    seguimiento.onNodConfirm = () {
      if (!mounted) return;
      if (!_objetivoGestualSeleccionado) {
        seguimiento.estado.value =
            'Primero haz dos parpadeos para seleccionar un control.';
        return;
      }
      final foco = FocusManager.instance.primaryFocus?.context;
      if (foco == null) {
        seguimiento.estado.value =
            'No hay un control enfocado que se pueda confirmar.';
        return;
      }
      Actions.maybeInvoke(foco, const ActivateIntent());
      setState(() => _objetivoGestualSeleccionado = false);
      seguimiento.estado.value =
          'Confirmación enviada al control seleccionado.';
    };
    seguimiento.onShakeCancel = () {
      if (!mounted) return;
      if (_objetivoGestualSeleccionado) {
        setState(() => _objetivoGestualSeleccionado = false);
        seguimiento.estado.value =
            'Selección cancelada. Niega otra vez para volver a la pantalla anterior.';
        return;
      }
      if (Navigator.of(context).canPop()) {
        Navigator.of(context).maybePop();
      } else {
        seguimiento.estado.value =
            'No hay una pantalla anterior a la que volver.';
      }
    };
    await seguimiento.activar();
    if (mounted) setState(() {});
  }

  Future<void> _establecerPreferenciaGestos(bool habilitados) async {
    await VitaSacraApp.of(context)?.cambiarGestosHabilitados(habilitados);
    if (!habilitados) await SeguimientoOcularService.instance.detener();
    if (mounted) setState(() {});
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

  Future<bool> _pedirSesion() async {
    if (_sesionIniciada) return true;

    await showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Inicia sesión'),
        content: const Text('Esta opción requiere una sesión iniciada.'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Entendido'),
          ),
        ],
      ),
    );

    return false;
  }

  Future<void> _abrirInformacionCuenta() async {
    if (!await _pedirSesion() || !mounted) return;

    await Navigator.push<void>(
      context,
      MaterialPageRoute<void>(
        builder: (context) => const InformacionCuentaView(),
      ),
    );

    if (mounted) {
      await _verificarSesion();
    }
  }

  Future<void> _abrirSolicitudRol() async {
    if (!await _pedirSesion() || !mounted) return;

    await Navigator.push<void>(
      context,
      MaterialPageRoute<void>(builder: (context) => const SolicitudRolView()),
    );

    if (mounted) {
      await _verificarSesion();
    }
  }

  Future<void> _mostrarSeguridad() async {
    if (!await _pedirSesion() || !mounted) return;

    await Navigator.push<void>(
      context,
      MaterialPageRoute<void>(
        builder: (context) => const CambiarContrasenaView(),
      ),
    );

    if (mounted) {
      await _verificarSesion();
    }
  }

  Future<void> _abrirIntereses() async {
    if (!await _pedirSesion() || !mounted) return;

    await Navigator.push<void>(
      context,
      MaterialPageRoute<void>(builder: (context) => const InteresesView()),
    );

    if (mounted) {
      await _verificarSesion();
    }
  }

  void _mostrarMensaje(String mensaje) {
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(mensaje)));
  }

  Widget _crearOpcion({
    required IconData icono,
    required String titulo,
    required String descripcion,
    required VoidCallback onTap,
  }) {
    final ColorScheme colores = Theme.of(context).colorScheme;

    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      clipBehavior: Clip.antiAlias,
      child: ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 5),
        leading: Icon(icono, color: colores.primary),
        title: Text(
          titulo,
          style: const TextStyle(fontWeight: FontWeight.w600),
        ),
        subtitle: Text(descripcion, style: const TextStyle(fontSize: 12)),
        trailing: const Icon(Icons.chevron_right),
        onTap: onTap,
      ),
    );
  }

  Widget _crearOpcionTema({
    required ThemeMode valor,
    required String titulo,
    required IconData icono,
    required ThemeMode temaActual,
  }) {
    final ColorScheme colores = Theme.of(context).colorScheme;
    final bool seleccionado = temaActual == valor;

    return Expanded(
      child: InkWell(
        borderRadius: BorderRadius.circular(10),
        onTap: () => _cambiarTema(valor),
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 4),
          decoration: BoxDecoration(
            color: seleccionado ? colores.primary : colores.surface,
            borderRadius: BorderRadius.circular(10),
            border: Border.all(
              color: seleccionado ? colores.primary : colores.outlineVariant,
            ),
          ),
          child: Column(
            children: [
              Icon(
                icono,
                size: 22,
                color: seleccionado ? colores.onPrimary : colores.onSurface,
              ),
              const SizedBox(height: 7),
              Text(
                titulo,
                textAlign: TextAlign.center,
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w600,
                  color: seleccionado ? colores.onPrimary : colores.onSurface,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _construirApariencia() {
    final ColorScheme colores = Theme.of(context).colorScheme;
    final ThemeMode temaActual = _obtenerTemaActual();
    final VitaSacraAppState? aplicacion = VitaSacraApp.of(context);
    final bool daltonico = aplicacion?.temaDaltonico ?? false;
    final bool altoContraste = aplicacion?.altoContraste ?? false;
    final double tamanoTexto = aplicacion?.factorTexto ?? 1.0;

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: colores.surfaceContainerLow,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(Icons.palette_outlined, color: colores.primary),
              const SizedBox(width: 10),
              const Text(
                'Tema de la aplicación',
                style: TextStyle(fontWeight: FontWeight.w600),
              ),
            ],
          ),
          const SizedBox(height: 16),
          Row(
            children: [
              _crearOpcionTema(
                valor: ThemeMode.light,
                titulo: 'Claro',
                icono: Icons.light_mode_outlined,
                temaActual: temaActual,
              ),
              const SizedBox(width: 8),
              _crearOpcionTema(
                valor: ThemeMode.dark,
                titulo: 'Oscuro',
                icono: Icons.dark_mode_outlined,
                temaActual: temaActual,
              ),
              const SizedBox(width: 8),
              _crearOpcionTema(
                valor: ThemeMode.system,
                titulo: 'Sistema',
                icono: Icons.brightness_auto_outlined,
                temaActual: temaActual,
              ),
            ],
          ),
          const SizedBox(height: 12),
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: const Text('Tema para daltonismo'),
            subtitle: const Text(
              'Paleta distinta con bordes y señales no basadas solo en colores.',
            ),
            value: daltonico,
            onChanged: (valor) => aplicacion?.cambiarTemaDaltonico(valor),
          ),
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: const Text('Alto contraste'),
            subtitle: const Text(
              'Aumenta la diferencia visual entre texto, fondo y bordes.',
            ),
            value: altoContraste,
            onChanged: (valor) => aplicacion?.cambiarAltoContraste(valor),
          ),
          const SizedBox(height: 8),
          Text(
            'Tamaño de letra',
            style: TextStyle(
              fontWeight: FontWeight.w600,
              color: colores.onSurface,
            ),
          ),
          SegmentedButton<double>(
            segments: const [
              ButtonSegment(value: 1.0, label: Text('Normal')),
              ButtonSegment(value: 1.18, label: Text('Grande')),
              ButtonSegment(value: 1.35, label: Text('Muy grande')),
            ],
            selected: {tamanoTexto},
            onSelectionChanged: (seleccion) {
              aplicacion?.cambiarTamanoTexto(seleccion.first);
            },
          ),
          const SizedBox(height: 12),
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: const Text('Lectura en voz alta'),
            subtitle: const Text(
              'Lee el artículo abierto. TalkBack o VoiceOver siguen siendo los lectores principales.',
            ),
            value: aplicacion?.lecturaVoz ?? false,
            onChanged: (valor) async {
              await aplicacion?.cambiarLecturaVoz(valor);
              if (!valor) {
                await LecturaVozService.instance.detener();
              }
            },
          ),
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: const Text('Habilitar controles de cámara por gesto'),
            subtitle: Semantics(
              liveRegion: true,
              child: Text(SeguimientoOcularService.instance.estado.value),
            ),
            value: aplicacion?.gestosHabilitados ?? false,
            onChanged: _establecerPreferenciaGestos,
          ),
          if (aplicacion?.gestosHabilitados == true)
            Wrap(
              spacing: 8,
              children: [
                FilledButton.tonalIcon(
                  onPressed: _activarSeguimientoOcular,
                  icon: Icon(
                    SeguimientoOcularService.instance.activo ||
                            SeguimientoOcularService.instance.pausado
                        ? Icons.stop
                        : Icons.videocam_outlined,
                  ),
                  label: Text(
                    SeguimientoOcularService.instance.activo ||
                            SeguimientoOcularService.instance.pausado
                        ? 'Desactivar cámara'
                        : 'Activar cámara en esta sesión',
                  ),
                ),
                if (SeguimientoOcularService.instance.activo ||
                    SeguimientoOcularService.instance.pausado) ...[
                  TextButton.icon(
                    onPressed: _alternarPausaSeguimiento,
                    icon: Icon(
                      SeguimientoOcularService.instance.pausado
                          ? Icons.play_arrow
                          : Icons.pause,
                    ),
                    label: Text(
                      SeguimientoOcularService.instance.pausado
                          ? 'Reanudar'
                          : 'Pausar',
                    ),
                  ),
                  TextButton.icon(
                    onPressed: SeguimientoOcularService.instance.recalibrar,
                    icon: const Icon(Icons.center_focus_strong),
                    label: const Text('Recalibrar'),
                  ),
                ],
              ],
            ),
          const Padding(
            padding: EdgeInsets.only(top: 4, bottom: 12),
            child: Text(
              'Estimación local de cámara: rostro para cambiar el objetivo, '
              'doble parpadeo para seleccionar, asentir para confirmar y '
              'negar para cancelar. No es control ocular preciso ni herramienta clínica.',
              style: TextStyle(fontSize: 12),
            ),
          ),
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: const Text('Comandos y dictado por voz'),
            subtitle: const Text(
              'Permite activar el micrófono manualmente para navegar y dictar. '
              'No se inicia automáticamente; la app no graba ni guarda audio. '
              'El reconocimiento depende del servicio de voz del dispositivo.',
            ),
            value: aplicacion?.comandosVozHabilitados ?? false,
            onChanged: (valor) async {
              await aplicacion?.cambiarComandosVoz(valor);
            },
          ),
          Text(
            'La apariencia seleccionada se aplica a toda la aplicación '
            'y se conserva al reiniciarla.',
            style: TextStyle(fontSize: 12, color: colores.onSurfaceVariant),
          ),
        ],
      ),
    );
  }

  Widget _construirContenido() {
    final ColorScheme colores = Theme.of(context).colorScheme;

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Text(
          'Configuración',
          style: TextStyle(
            fontSize: 23,
            fontWeight: FontWeight.bold,
            color: colores.primary,
          ),
        ),
        const SizedBox(height: 6),
        Text(
          'Administra tu cuenta y personaliza la aplicación.',
          style: TextStyle(color: colores.onSurfaceVariant),
        ),
        const SizedBox(height: 28),
        Text(
          'Apariencia',
          style: TextStyle(
            fontSize: 18,
            fontWeight: FontWeight.bold,
            color: colores.onSurface,
          ),
        ),
        const SizedBox(height: 12),
        _construirApariencia(),
        const SizedBox(height: 28),
        Text(
          'Personalización',
          style: TextStyle(
            fontSize: 18,
            fontWeight: FontWeight.bold,
            color: colores.onSurface,
          ),
        ),
        const SizedBox(height: 12),
        _crearOpcion(
          icono: Icons.tune_outlined,
          titulo: 'Mis intereses',
          descripcion:
              'Elige categorías para personalizar tus recomendaciones.',
          onTap: _abrirIntereses,
        ),
        const SizedBox(height: 18),
        Text(
          'Cuenta y seguridad',
          style: TextStyle(
            fontSize: 18,
            fontWeight: FontWeight.bold,
            color: colores.onSurface,
          ),
        ),
        const SizedBox(height: 12),
        _crearOpcion(
          icono: Icons.person_outline,
          titulo: 'Información de mi cuenta',
          descripcion: 'Consultar y editar nombre y domicilio opcional.',
          onTap: _abrirInformacionCuenta,
        ),
        _crearOpcion(
          icono: Icons.assignment_outlined,
          titulo: 'Solicitar rol adicional',
          descripcion: 'Solicita Autor o Anunciante para revisión.',
          onTap: _abrirSolicitudRol,
        ),
        _crearOpcion(
          icono: Icons.lock_outline,
          titulo: 'Seguridad de la cuenta',
          descripcion: 'Cambiar la contraseña de la cuenta.',
          onTap: _mostrarSeguridad,
        ),
        const SizedBox(height: 24),
      ],
    );
  }

  @override
  void dispose() {
    _authService.cerrarServicio();
    SeguimientoOcularService.instance.onTargetMove = null;
    SeguimientoOcularService.instance.onDoubleBlink = null;
    SeguimientoOcularService.instance.onNodConfirm = null;
    SeguimientoOcularService.instance.onShakeCancel = null;
    SeguimientoOcularService.instance.estado.removeListener(
      _actualizarSeguimiento,
    );
    SeguimientoOcularService.instance.detener();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final ColorScheme colores = Theme.of(context).colorScheme;

    return Scaffold(
      backgroundColor: colores.surface,
      appBar: AppBar(title: const Text('Configuración'), centerTitle: true),
      body: SafeArea(
        child: _cargando
            ? const Center(child: CircularProgressIndicator())
            : _construirContenido(),
      ),
    );
  }
}
