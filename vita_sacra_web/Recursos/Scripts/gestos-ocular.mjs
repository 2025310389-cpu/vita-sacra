function mediana(valores) {
    var ordenados = valores.slice().sort(function (a, b) { return a - b; });
    return ordenados[Math.floor(ordenados.length / 2)];
}

function poseValida(pose) {
    return pose && Number.isFinite(pose.yaw) && Number.isFinite(pose.pitch);
}

export function crearDetectorGestos() {
    var muestrasNeutras = [];
    var referencia = null;
    var armado = false;
    var neutrosConsecutivos = 0;
    var fase = null;
    var ultimoCambio = 0;
    var ultimoGesto = 0;

    function cercaDeNeutral(pose) {
        return Math.abs(pose.yaw - referencia.yaw) < 0.075 &&
            Math.abs(pose.pitch - referencia.pitch) < 0.035;
    }

    function restablecer() {
        muestrasNeutras = [];
        referencia = null;
        armado = false;
        neutrosConsecutivos = 0;
        fase = null;
        ultimoCambio = 0;
        ultimoGesto = 0;
    }

    function observar(pose, ahora) {
        if (!poseValida(pose)) {
            restablecer();
            return null;
        }

        if (!referencia) {
            muestrasNeutras.push(pose);
            if (muestrasNeutras.length > 12) muestrasNeutras.shift();
            if (muestrasNeutras.length === 12) {
                referencia = {
                    yaw: mediana(muestrasNeutras.map(function (muestra) { return muestra.yaw; })),
                    pitch: mediana(muestrasNeutras.map(function (muestra) { return muestra.pitch; }))
                };
            }
            return null;
        }

        var yaw = pose.yaw - referencia.yaw;
        var pitch = pose.pitch - referencia.pitch;
        var neutral = cercaDeNeutral(pose);

        if (!armado) {
            neutrosConsecutivos = neutral ? neutrosConsecutivos + 1 : 0;
            if (neutrosConsecutivos >= 8 && ahora - ultimoGesto >= 700) {
                armado = true;
                fase = null;
            }
            return null;
        }

        if (!fase) {
            if (Math.abs(yaw) >= 0.14) {
                fase = { tipo: 'no', ladoInicial: Math.sign(yaw), ladoOpuesto: false };
                ultimoCambio = ahora;
                return null;
            }
            if (Math.abs(pitch) >= 0.055) {
                fase = { tipo: 'si' };
                ultimoCambio = ahora;
                return null;
            }
            return null;
        }

        if (fase.tipo === 'si') {
            if (!neutral && Math.abs(pitch) >= 0.055) ultimoCambio = ahora;
            if (neutral && ahora - ultimoCambio >= 180) {
                ultimoGesto = ahora;
                armado = false;
                neutrosConsecutivos = 0;
                fase = null;
                return 'si';
            }
            return null;
        }

        if (!fase.ladoOpuesto && Math.sign(yaw) === -fase.ladoInicial && Math.abs(yaw) >= 0.14) {
            fase.ladoOpuesto = true;
            ultimoCambio = ahora;
        } else if (fase.ladoOpuesto && neutral && ahora - ultimoCambio >= 180) {
            ultimoGesto = ahora;
            armado = false;
            neutrosConsecutivos = 0;
            fase = null;
            return 'no';
        }

        if (ahora - ultimoCambio > 1800) fase = null;
        return null;
    }

    return { observar: observar, restablecer: restablecer };
}

export function miradaEstable(muestras, tolerancia) {
    if (!Array.isArray(muestras) || muestras.length < 10) return false;
    var xs = muestras.map(function (muestra) { return muestra.x; });
    var ys = muestras.map(function (muestra) { return muestra.y; });
    return Math.max.apply(null, xs) - Math.min.apply(null, xs) <= tolerancia &&
        Math.max.apply(null, ys) - Math.min.apply(null, ys) <= tolerancia;
}

export function medianaMirada(muestras) {
    return {
        x: mediana(muestras.map(function (muestra) { return muestra.x; })),
        y: mediana(muestras.map(function (muestra) { return muestra.y; }))
    };
}

export function mapearMirada(mirada, calibracion) {
    if (!mirada || !calibracion) return null;
    var x = mirada.x * calibracion.x[0] + mirada.y * calibracion.x[1] + calibracion.x[2];
    var y = mirada.x * calibracion.y[0] + mirada.y * calibracion.y[1] + calibracion.y[2];
    if (!Number.isFinite(x) || !Number.isFinite(y)) return null;
    return {
        x: Math.max(0.03, Math.min(0.97, x)),
        y: Math.max(0.03, Math.min(0.97, y))
    };
}
