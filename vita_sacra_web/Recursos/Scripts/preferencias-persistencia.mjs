const valoresPermitidos = {
    'vita-sacra-tema': ['claro', 'oscuro'],
    'vita-sacra-daltonico': ['0', '1'],
    'vita-sacra-alto-contraste': ['0', '1'],
    'vita-sacra-texto': ['normal', 'grande', 'muy-grande'],
    'vita-sacra-lectura': ['0', '1'],
    'vita-sacra-dictado': ['0', '1'],
    'vita-sacra-ocular': ['0', '1']
};

export const clavesPreferencias = Object.keys(valoresPermitidos);

export function clavePreferencias(alcance, clave) {
    return 'vita-sacra-preferencias-v2:' + alcance + ':' + clave;
}

export function filtrarPreferencias(preferencias) {
    var resultado = {};
    clavesPreferencias.forEach(function (clave) {
        var valor = preferencias && preferencias[clave];
        if (valoresPermitidos[clave].indexOf(valor) >= 0) resultado[clave] = valor;
    });
    return resultado;
}

export function guardarPreferenciasPendientes(almacenamiento, hashCorreo, preferencias) {
    if (!hashCorreo) return false;
    try {
        almacenamiento.setItem(
            'vita-sacra-preferencias-pendientes:' + hashCorreo,
            JSON.stringify(filtrarPreferencias(preferencias))
        );
        return true;
    } catch (error) {
        return false;
    }
}

export function migrarPreferenciasPendientes(almacenamiento, idUsuario, hashCorreo) {
    if (!idUsuario || !hashCorreo) return { migradas: false, preferencias: {} };
    var alcance = 'usuario-' + idUsuario;
    var clavePendiente = 'vita-sacra-preferencias-pendientes:' + hashCorreo;
    try {
        var serializado = almacenamiento.getItem(clavePendiente);
        if (!serializado) return { migradas: false, preferencias: {} };

        var yaConfiguradas = clavesPreferencias.some(function (clave) {
            return almacenamiento.getItem(clavePreferencias(alcance, clave)) !== null;
        });
        var preferencias = filtrarPreferencias(JSON.parse(serializado));
        if (!yaConfiguradas) {
            Object.keys(preferencias).forEach(function (clave) {
                almacenamiento.setItem(clavePreferencias(alcance, clave), preferencias[clave]);
            });
        }
        almacenamiento.removeItem(clavePendiente);
        return { migradas: !yaConfiguradas, preferencias: yaConfiguradas ? {} : preferencias };
    } catch (error) {
        return { migradas: false, preferencias: {} };
    }
}
