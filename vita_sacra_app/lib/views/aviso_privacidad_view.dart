import 'package:flutter/material.dart';

class AvisoPrivacidadView extends StatelessWidget {
  const AvisoPrivacidadView({super.key});

  static const String version = '1.0';
  static const String correoContacto = 'system.vitasacra@gmail.com';

  @override
  Widget build(BuildContext context) {
    final ColorScheme colores = Theme.of(context).colorScheme;
    final TextTheme textos = Theme.of(context).textTheme;

    return Scaffold(
      appBar: AppBar(title: const Text('Aviso de Privacidad')),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(20),
          children: [
            Text(
              'Vita Sacra',
              style: textos.headlineMedium?.copyWith(
                color: colores.primary,
                fontWeight: FontWeight.bold,
              ),
            ),
            const SizedBox(height: 4),
            Text(
              'Aviso de Privacidad · Versión $version',
              style: textos.titleMedium,
            ),
            const SizedBox(height: 20),
            Text(
              'Este aviso explica qué datos personales puede recopilar Vita '
              'Sacra al crear una cuenta y usar sus funciones, para qué se '
              'utilizan y cómo puedes contactar al equipo del proyecto.',
              style: textos.bodyLarge,
            ),
            const SizedBox(height: 20),
            _seccion(
              context,
              titulo: '1. Responsable y contacto',
              contenido:
                  'El equipo del proyecto Vita Sacra es responsable del '
                  'tratamiento de los datos personales proporcionados en la '
                  'aplicación y el sitio web. Para consultas o solicitudes '
                  'relacionadas con tus datos, escribe a $correoContacto.',
            ),
            _seccion(
              context,
              titulo: '2. Datos que podemos recopilar',
              contenido:
                  'Al registrarte se solicitan nombre, correo electrónico y '
                  'contraseña. La contraseña se procesa para proteger la '
                  'cuenta y no debe almacenarse como texto legible. Según las '
                  'funciones que utilices, también pueden tratarse datos '
                  'opcionales del perfil, como dirección o fotografía, y el '
                  'contenido que envíes, como comentarios o reportes. El '
                  'servicio puede generar datos técnicos de sesión y seguridad '
                  'necesarios para autenticar y proteger la cuenta.',
            ),
            _seccion(
              context,
              titulo: '3. Finalidades',
              contenido:
                  'Los datos se utilizan para crear y administrar tu cuenta, '
                  'verificar el correo electrónico, permitir el acceso a las '
                  'funciones solicitadas, mantener la seguridad del servicio, '
                  'moderar contenido y atender reportes o solicitudes sobre '
                  'la cuenta.',
            ),
            _seccion(
              context,
              titulo: '4. Datos opcionales y contenido público',
              contenido:
                  'Los datos opcionales del perfil solo deben proporcionarse '
                  'si decides usar esas funciones. Los comentarios que '
                  'publiques pueden ser visibles para otras personas. Evita '
                  'incluir en ellos datos personales tuyos o de terceros.',
            ),
            _seccion(
              context,
              titulo: '5. Conservación y seguridad',
              contenido:
                  'Los datos se conservarán mientras sean necesarios para '
                  'operar la cuenta, prestar las funciones solicitadas y '
                  'atender obligaciones aplicables. Vita Sacra aplica medidas '
                  'razonables para protegerlos; ningún sistema puede garantizar '
                  'seguridad absoluta.',
            ),
            _seccion(
              context,
              titulo: '6. Derechos y solicitudes',
              contenido:
                  'Puedes solicitar información sobre tus datos, pedir su '
                  'corrección o eliminación, o retirar tu consentimiento '
                  'cuando corresponda, escribiendo a $correoContacto. Para '
                  'proteger tu cuenta, el equipo puede pedir información '
                  'razonable para verificar tu identidad antes de atender la '
                  'solicitud.',
            ),
            _seccion(
              context,
              titulo: '7. Cambios a este aviso',
              contenido:
                  'Si cambia el tratamiento de datos, se actualizará este '
                  'aviso y su número de versión. La aceptación registrada '
                  'corresponde a la versión que se mostró al crear la cuenta.',
            ),
            const SizedBox(height: 8),
            Text(
              'Versión $version · Contacto: $correoContacto',
              style: textos.bodySmall?.copyWith(
                color: colores.onSurfaceVariant,
              ),
            ),
            const SizedBox(height: 16),
            Text(
              'Aviso informativo preparado para el proyecto académico Vita '
              'Sacra. La institución responsable debe revisarlo y completar '
              'los datos legales correspondientes antes de utilizarlo como '
              'aviso oficial.',
              style: textos.bodySmall?.copyWith(
                color: colores.onSurfaceVariant,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _seccion(
    BuildContext context, {
    required String titulo,
    required String contenido,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            titulo,
            style: Theme.of(context).textTheme.titleMedium
                ?.copyWith(fontWeight: FontWeight.bold),
          ),
          const SizedBox(height: 8),
          Text(contenido),
        ],
      ),
    );
  }
}
