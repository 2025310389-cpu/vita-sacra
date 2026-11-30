enum TipoComandoVoz {
  seleccionarApartado,
  seleccionarCampo,
  iniciarDictado,
  detener,
  cancelar,
  desconocido,
}

class ComandoVoz {
  const ComandoVoz(this.tipo, {this.destino});

  final TipoComandoVoz tipo;
  final String? destino;
}

class AnalizadorComandosVoz {
  static const Map<String, String> _apartados = {
    'inicio': 'inicio',
    'principal': 'inicio',
    'buscar': 'buscar',
    'busqueda': 'buscar',
    'categorias': 'categorias',
    'recomendaciones': 'recomendaciones',
    'guardados': 'guardados',
    'establecimientos': 'establecimientos',
    'medicamentos': 'medicamentos',
    'anatomia': 'anatomia',
    'perfil': 'perfil',
    'configuracion': 'configuracion',
  };

  static const Map<String, String> _campos = {
    'correo': 'correo',
    'email': 'correo',
    'contraseña': 'contrasena',
    'contrasena': 'contrasena',
    'buscar': 'buscar',
    'busqueda': 'buscar',
  };

  static ComandoVoz analizar(String frase) {
    final normalized = _normalizar(frase);
    if (normalized.isEmpty) {
      return const ComandoVoz(TipoComandoVoz.desconocido);
    }

    if (const {
      'detener dictado',
      'parar dictado',
      'terminar dictado',
      'cancelar dictado',
      'deja de dictar',
      'dejar de dictar',
      'detener escucha',
      'parar escucha',
      'dejar de escuchar',
    }.contains(normalized)) {
      return const ComandoVoz(TipoComandoVoz.detener);
    }
    if (const {
      'cancelar',
      'cancela',
      'volver',
      'regresar',
    }.contains(normalized)) {
      return const ComandoVoz(TipoComandoVoz.cancelar);
    }
    if (const {
      'dictar',
      'iniciar dictado',
      'empezar dictado',
    }.contains(normalized)) {
      return const ComandoVoz(TipoComandoVoz.iniciarDictado);
    }

    final fieldPhrase = normalized
        .replaceFirst(RegExp(r'^(campo|apartado)\s+'), '')
        .replaceFirst(RegExp(r'^(seleccionar|enfocar)\s+'), '')
        .trim();
    final field = _campos[fieldPhrase];
    if (field != null) {
      return ComandoVoz(TipoComandoVoz.seleccionarCampo, destino: field);
    }

    var sectionPhrase = normalized
        .replaceFirst(RegExp(r'^(quiero\s+)?(ir|ve|navega)\s+a\s+'), '')
        .replaceFirst(RegExp(r'^(abre|abrir|mostrar|muestra)\s+'), '')
        .replaceFirst(RegExp(r'^(el|la|los|las)\s+'), '')
        .replaceFirst(RegExp(r'^(apartado|seccion|módulo|modulo)\s+'), '')
        .replaceFirst(RegExp(r'^de\s+'), '')
        .trim();
    if (sectionPhrase.endsWith(' por favor')) {
      sectionPhrase = sectionPhrase.substring(
        0,
        sectionPhrase.length - ' por favor'.length,
      );
    }
    final section = _apartados[sectionPhrase];
    if (section != null) {
      return ComandoVoz(TipoComandoVoz.seleccionarApartado, destino: section);
    }
    return const ComandoVoz(TipoComandoVoz.desconocido);
  }

  static String _normalizar(String frase) {
    return frase
        .toLowerCase()
        .trim()
        .replaceAll(RegExp(r'[.,;:!?¿¡]'), '')
        .replaceAll('á', 'a')
        .replaceAll('é', 'e')
        .replaceAll('í', 'i')
        .replaceAll('ó', 'o')
        .replaceAll('ú', 'u')
        .replaceAll(RegExp(r'\s+'), ' ');
  }
}
