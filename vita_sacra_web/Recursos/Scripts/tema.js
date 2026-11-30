(function () {
    'use strict';

    var claveTema = 'vita-sacra-tema';
    var claveDaltonico = 'vita-sacra-daltonico';
    var claveContraste = 'vita-sacra-alto-contraste';
    var claveTexto = 'vita-sacra-texto';
    var claveLectura = 'vita-sacra-lectura';
    var claveDictado = 'vita-sacra-dictado';
    var botonTema = document.getElementById('cambiarTema');

    function leerClave(clave, valoresPermitidos) {
        try {
            var valor = window.localStorage.getItem(clave);
            return valoresPermitidos.indexOf(valor) >= 0 ? valor : null;
        } catch (error) {
            return null;
        }
    }

    function guardarClave(clave, valor) {
        try {
            window.localStorage.setItem(clave, valor);
        } catch (error) {
            // El cambio sigue activo durante la página actual.
        }
    }

    function aplicarTema(tema) {
        var oscuro = tema === 'oscuro';
        document.body.classList.toggle('tema-oscuro', oscuro);
        if (botonTema) {
            botonTema.setAttribute('aria-pressed', oscuro ? 'true' : 'false');
            botonTema.textContent = oscuro ? 'Modo claro' : 'Modo oscuro';
        }
    }

    function aplicarPreferencias() {
        var daltonico = leerClave(claveDaltonico, ['1']) === '1';
        var contraste = leerClave(claveContraste, ['1']) === '1';
        var texto = leerClave(claveTexto, ['normal', 'grande', 'muy-grande']);

        document.body.classList.toggle('tema-daltonico', daltonico);
        document.body.classList.toggle('alto-contraste', contraste);
        document.body.classList.remove('texto-grande', 'texto-muy-grande');
        if (texto === 'grande') document.body.classList.add('texto-grande');
        if (texto === 'muy-grande') document.body.classList.add('texto-muy-grande');

        actualizarBotonesAccesibles(daltonico, contraste, texto);
    }

    function actualizarBotonesAccesibles(daltonico, contraste, texto) {
        document.querySelectorAll('[data-accesibilidad]').forEach(function (boton) {
            var accion = boton.getAttribute('data-accesibilidad');
            var activo = false;
            if (accion === 'daltonico') activo = daltonico;
            if (accion === 'contraste') activo = contraste;
            if (accion === 'texto-grande') activo = texto === 'grande';
            if (accion === 'texto-muy-grande') activo = texto === 'muy-grande';
            if (accion === 'dictado') activo = leerClave(claveDictado, ['1']) === '1';
            if (accion === 'lectura') activo = leerClave(claveLectura, ['1']) === '1';
            boton.setAttribute('aria-pressed', activo ? 'true' : 'false');
        });
    }

    aplicarTema(leerClave(claveTema, ['claro', 'oscuro']) || 'claro');
    aplicarPreferencias();

    if (botonTema) {
        botonTema.addEventListener('click', function () {
            var siguiente = document.body.classList.contains('tema-oscuro') ? 'claro' : 'oscuro';
            aplicarTema(siguiente);
            guardarClave(claveTema, siguiente);
        });
    }

    document.querySelectorAll('[data-accesibilidad]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            var accion = boton.getAttribute('data-accesibilidad');
            if (accion === 'daltonico') {
                var activo = document.body.classList.toggle('tema-daltonico');
                guardarClave(claveDaltonico, activo ? '1' : '0');
            } else if (accion === 'contraste') {
                var contrasteActivo = document.body.classList.toggle('alto-contraste');
                guardarClave(claveContraste, contrasteActivo ? '1' : '0');
            } else if (accion === 'texto-normal') {
                guardarClave(claveTexto, 'normal');
            } else if (accion === 'texto-grande') {
                guardarClave(claveTexto, 'grande');
            } else if (accion === 'texto-muy-grande') {
                guardarClave(claveTexto, 'muy-grande');
            } else if (accion === 'lectura') {
                var lecturaActiva = boton.getAttribute('aria-pressed') !== 'true';
                boton.setAttribute('aria-pressed', lecturaActiva ? 'true' : 'false');
                guardarClave(claveLectura, lecturaActiva ? '1' : '0');
                if (!lecturaActiva && 'speechSynthesis' in window) window.speechSynthesis.cancel();
            } else if (accion === 'dictado') {
                var dictadoActivo = boton.getAttribute('aria-pressed') !== 'true';
                boton.setAttribute('aria-pressed', dictadoActivo ? 'true' : 'false');
                guardarClave(claveDictado, dictadoActivo ? '1' : '0');
                if (!dictadoActivo && reconocimientoVoz) reconocimientoVoz.stop();
            } else if (accion === 'ocular') {
                if (inicioSeguimientoEnCurso || boton.getAttribute('aria-pressed') === 'true') {
                    detenerSeguimientoOcular();
                } else {
                    solicitarSeguimientoOcular();
                }
            }
            aplicarPreferencias();
        });
    });

    var lecturaActivada = leerClave(claveLectura, ['1']) === '1';
    var botonLectura = document.querySelector('[data-accesibilidad="lectura"]');
    if (botonLectura) botonLectura.setAttribute('aria-pressed', lecturaActivada ? 'true' : 'false');

    var ClaseReconocimiento = window.SpeechRecognition || window.webkitSpeechRecognition;
    var reconocimientoVoz = ClaseReconocimiento ? new ClaseReconocimiento() : null;

    if (reconocimientoVoz) {
        reconocimientoVoz.lang = 'es-MX';
        reconocimientoVoz.continuous = false;
        reconocimientoVoz.interimResults = true;

        reconocimientoVoz.onresult = function (evento) {
            var campoActivo = document.activeElement;
            if (!campoActivo || !/^(INPUT|TEXTAREA)$/i.test(campoActivo.tagName)) return;

            var texto = '';
            for (var indice = evento.resultIndex; indice < evento.results.length; indice++) {
                texto += evento.results[indice][0].transcript;
            }
            if (texto.trim()) campoActivo.value = texto.trim();
        };

        reconocimientoVoz.onerror = function () {
            document.querySelectorAll('[data-accesibilidad="dictado"]').forEach(function (boton) {
                boton.setAttribute('aria-pressed', 'false');
                boton.textContent = 'Dictado no disponible';
            });
            guardarClave(claveDictado, '0');
        };
    } else {
        document.querySelectorAll('[data-accesibilidad="dictado"]').forEach(function (boton) {
            boton.disabled = true;
            boton.textContent = 'Dictado no disponible';
        });
    }

    document.addEventListener('focusin', function (evento) {
        var campo = evento.target;
        if (
            reconocimientoVoz &&
            leerClave(claveDictado, ['1']) === '1' &&
            /^(INPUT|TEXTAREA)$/i.test(campo.tagName)
        ) {
            try {
                reconocimientoVoz.start();
            } catch (error) {
                // Evita reinicios simultáneos si el navegador ya escucha.
            }
        }
    });

    var seguimientoActivo = false;
    var pistaSeguimiento = null;
    var videoSeguimiento = null;
    var detectorSeguimiento = null;
    var cursorOcular = null;
    var animacionSeguimiento = 0;
    var solicitudSeguimientoOcular = 0;
    var inicioSeguimientoEnCurso = false;
    var parpadeoAnterior = false;
    var parpadeosRapidos = [];
    var puntosCalibracion = null;
    var calibracionActual = null;
    var historialMirada = [];
    var miradaSuavizada = null;
    var rostroDetectadoAnteriormente = null;
    var elementoSeleccionadoOcular = null;
    var temporizadorSeleccionOcular = 0;

    function actualizarEstadoOcular(texto, activo) {
        seguimientoActivo = !!activo;
        document.querySelectorAll('.estado-ocular').forEach(function (estado) {
            estado.textContent = texto;
        });
        document.querySelectorAll('[data-accesibilidad="ocular"]').forEach(function (boton) {
            boton.setAttribute('aria-pressed', activo ? 'true' : 'false');
            boton.textContent = activo
                ? 'Desactivar seguimiento ocular'
                : inicioSeguimientoEnCurso
                    ? 'Cancelar activación del seguimiento ocular'
                    : 'Activar seguimiento ocular';
        });
        document.querySelectorAll('[data-calibrar-ocular]').forEach(function (boton) {
            boton.disabled = !activo || !!calibracionActual;
        });
    }

    function agregarControlesCalibracion() {
        document.querySelectorAll('[data-accesibilidad="ocular"]').forEach(function (boton) {
            var contenedor = boton.parentNode;
            if (!contenedor || contenedor.querySelector('[data-calibrar-ocular]')) return;

            var calibrar = document.createElement('button');
            calibrar.type = 'button';
            calibrar.textContent = 'Calibrar mirada';
            calibrar.setAttribute('data-calibrar-ocular', '');
            calibrar.setAttribute('aria-describedby', 'instrucciones-calibracion-ocular');
            calibrar.disabled = true;
            calibrar.addEventListener('click', iniciarCalibracionOcular);
            boton.insertAdjacentElement('afterend', calibrar);
        });

        if (!document.getElementById('instrucciones-calibracion-ocular')) {
            var instrucciones = document.createElement('span');
            instrucciones.id = 'instrucciones-calibracion-ocular';
            instrucciones.className = 'solo-lectores';
            instrucciones.textContent = 'Requiere activar la cámara con consentimiento. Mira cada punto y haz dos parpadeos para registrarlo.';
            document.body.appendChild(instrucciones);
        }
    }

    function crearConsentimientoOcular() {
        var existente = document.getElementById('consentimiento-ocular');
        if (existente) return existente;

        var dialogo = document.createElement('dialog');
        dialogo.id = 'consentimiento-ocular';
        dialogo.className = 'dialogo-consentimiento-ocular';
        dialogo.setAttribute('aria-labelledby', 'titulo-consentimiento-ocular');
        dialogo.innerHTML =
            '<h2 id="titulo-consentimiento-ocular">Consentimiento para seguimiento ocular</h2>' +
            '<p>La cámara se utiliza únicamente para interpretar movimientos faciales y parpadeos en este dispositivo.</p>' +
            '<ul>' +
            '<li>No se guardan fotos, vídeos ni datos faciales.</li>' +
            '<li>No se envían imágenes ni datos de mirada a Vita Sacra.</li>' +
            '<li>El procesamiento se realiza localmente cuando el navegador admite el modelo.</li>' +
            '<li>La cámara solo estima hacia dónde miras; la precisión depende de la cámara, la luz y tu posición.</li>' +
            '<li>Calibra en esta página y haz dos parpadeos seguidos para seleccionar el control bajo el cursor.</li>' +
            '</ul>' +
            '<div class="acciones-consentimiento">' +
            '<button type="button" data-consentimiento="cancelar" class="boton-secundario">Cancelar</button>' +
            '<button type="button" data-consentimiento="aceptar">Aceptar y activar cámara</button>' +
            '</div>';
        document.body.appendChild(dialogo);
        return dialogo;
    }

    function solicitarSeguimientoOcular() {
        var dialogo = crearConsentimientoOcular();
        if (typeof dialogo.showModal === 'function') {
            dialogo.showModal();
        } else {
            dialogo.setAttribute('open', 'open');
        }

        dialogo.querySelector('[data-consentimiento="cancelar"]').onclick = function () {
            dialogo.close();
            actualizarEstadoOcular('Seguimiento desactivado.', false);
        };
        dialogo.querySelector('[data-consentimiento="aceptar"]').onclick = function () {
            dialogo.close();
            iniciarSeguimientoOcular();
        };
    }

    function puntoValido(punto) {
        return punto && Number.isFinite(punto.x) && Number.isFinite(punto.y);
    }

    function extraerMirada(puntos) {
        var irisIzquierdo = puntos[468];
        var irisDerecho = puntos[473];
        var esquinaIzquierdaExterior = puntos[33];
        var esquinaIzquierdaInterior = puntos[133];
        var esquinaDerechaInterior = puntos[362];
        var esquinaDerechaExterior = puntos[263];
        var parpadoIzquierdoSuperior = puntos[159];
        var parpadoIzquierdoInferior = puntos[145];
        var parpadoDerechoSuperior = puntos[386];
        var parpadoDerechoInferior = puntos[374];
        var referencias = [
            irisIzquierdo, irisDerecho,
            esquinaIzquierdaExterior, esquinaIzquierdaInterior,
            esquinaDerechaInterior, esquinaDerechaExterior,
            parpadoIzquierdoSuperior, parpadoIzquierdoInferior,
            parpadoDerechoSuperior, parpadoDerechoInferior
        ];

        if (!referencias.every(puntoValido)) return null;

        var anchoOjoIzquierdo = esquinaIzquierdaInterior.x - esquinaIzquierdaExterior.x;
        var anchoOjoDerecho = esquinaDerechaExterior.x - esquinaDerechaInterior.x;
        var altoOjoIzquierdo = parpadoIzquierdoInferior.y - parpadoIzquierdoSuperior.y;
        var altoOjoDerecho = parpadoDerechoInferior.y - parpadoDerechoSuperior.y;
        if (Math.abs(anchoOjoIzquierdo) < 0.01 || Math.abs(anchoOjoDerecho) < 0.01 ||
            Math.abs(altoOjoIzquierdo) < 0.005 || Math.abs(altoOjoDerecho) < 0.005) {
            return null;
        }

        return {
            x: (
                (irisIzquierdo.x - esquinaIzquierdaExterior.x) / anchoOjoIzquierdo +
                (irisDerecho.x - esquinaDerechaInterior.x) / anchoOjoDerecho
            ) / 2,
            y: (
                (irisIzquierdo.y - parpadoIzquierdoSuperior.y) / altoOjoIzquierdo +
                (irisDerecho.y - parpadoDerechoSuperior.y) / altoOjoDerecho
            ) / 2
        };
    }

    function resolverSistema3x3(matriz, vector) {
        var aumentada = matriz.map(function (fila, indice) {
            return fila.slice().concat(vector[indice]);
        });

        for (var columna = 0; columna < 3; columna++) {
            var pivote = columna;
            for (var fila = columna + 1; fila < 3; fila++) {
                if (Math.abs(aumentada[fila][columna]) > Math.abs(aumentada[pivote][columna])) {
                    pivote = fila;
                }
            }
            if (Math.abs(aumentada[pivote][columna]) < 1e-8) return null;

            var temporal = aumentada[columna];
            aumentada[columna] = aumentada[pivote];
            aumentada[pivote] = temporal;
            var divisor = aumentada[columna][columna];
            for (var indiceColumna = columna; indiceColumna < 4; indiceColumna++) {
                aumentada[columna][indiceColumna] /= divisor;
            }

            for (var indiceFila = 0; indiceFila < 3; indiceFila++) {
                if (indiceFila === columna) continue;
                var factor = aumentada[indiceFila][columna];
                for (var indice = columna; indice < 4; indice++) {
                    aumentada[indiceFila][indice] -= factor * aumentada[columna][indice];
                }
            }
        }

        return [aumentada[0][3], aumentada[1][3], aumentada[2][3]];
    }

    function ajustarCoordenadasCalibracion(muestras, propiedad) {
        var matriz = [[0, 0, 0], [0, 0, 0], [0, 0, 0]];
        var vector = [0, 0, 0];

        muestras.forEach(function (muestra) {
            var valores = [muestra.mirada.x, muestra.mirada.y, 1];
            for (var fila = 0; fila < 3; fila++) {
                vector[fila] += valores[fila] * muestra.pantalla[propiedad];
                for (var columna = 0; columna < 3; columna++) {
                    matriz[fila][columna] += valores[fila] * valores[columna];
                }
            }
        });

        return resolverSistema3x3(matriz, vector);
    }

    function crearCalibracion(muestras) {
        if (muestras.length < 3) return null;
        var coeficientesX = ajustarCoordenadasCalibracion(muestras, 'x');
        var coeficientesY = ajustarCoordenadasCalibracion(muestras, 'y');
        return coeficientesX && coeficientesY
            ? { x: coeficientesX, y: coeficientesY }
            : null;
    }

    function mapearMirada(mirada, calibracion) {
        if (!mirada || !calibracion) return null;
        var x = mirada.x * calibracion.x[0] + mirada.y * calibracion.x[1] + calibracion.x[2];
        var y = mirada.x * calibracion.y[0] + mirada.y * calibracion.y[1] + calibracion.y[2];
        if (!Number.isFinite(x) || !Number.isFinite(y)) return null;
        return {
            x: Math.max(0.03, Math.min(0.97, x)),
            y: Math.max(0.03, Math.min(0.97, y))
        };
    }

    function medianaMirada(muestras) {
        function mediana(propiedad) {
            var valores = muestras.map(function (muestra) {
                return muestra[propiedad];
            }).sort(function (a, b) {
                return a - b;
            });
            return valores[Math.floor(valores.length / 2)];
        }
        return { x: mediana('x'), y: mediana('y') };
    }

    function mostrarPuntoCalibracion() {
        if (!calibracionActual) return;
        var objetivo = calibracionActual.objetivos[calibracionActual.indice];
        calibracionActual.punto.style.left = (objetivo.x * 100) + '%';
        calibracionActual.punto.style.top = (objetivo.y * 100) + '%';
        actualizarEstadoOcular(
            'Calibración ' + (calibracionActual.indice + 1) + ' de ' +
            calibracionActual.objetivos.length + ': mira el punto y haz dos parpadeos para registrarlo.',
            true
        );
    }

    function cancelarCalibracionOcular() {
        if (!calibracionActual) return;
        var boton = calibracionActual.boton;
        calibracionActual.capa.remove();
        calibracionActual = null;
        actualizarEstadoOcular('Calibración cancelada. La cámara estima la mirada; calibra para habilitar la selección.', true);
        if (boton) boton.focus();
    }

    function iniciarCalibracionOcular(evento) {
        if (!seguimientoActivo || calibracionActual) return;
        var boton = evento.currentTarget;
        var capa = document.createElement('div');
        capa.className = 'calibracion-ocular';
        capa.setAttribute('role', 'group');
        capa.setAttribute('aria-label', 'Calibración de la estimación de mirada');

        var punto = document.createElement('span');
        punto.className = 'punto-calibracion-ocular';
        punto.setAttribute('aria-hidden', 'true');
        capa.appendChild(punto);

        var cancelar = document.createElement('button');
        cancelar.type = 'button';
        cancelar.className = 'cancelar-calibracion-ocular';
        cancelar.textContent = 'Cancelar calibración';
        cancelar.addEventListener('click', cancelarCalibracionOcular);
        capa.appendChild(cancelar);
        capa.addEventListener('keydown', function (tecla) {
            if (tecla.key === 'Escape') cancelarCalibracionOcular();
        });
        document.body.appendChild(capa);

        calibracionActual = {
            boton: boton,
            capa: capa,
            punto: punto,
            indice: 0,
            objetivos: [
                { x: 0.1, y: 0.1 },
                { x: 0.9, y: 0.1 },
                { x: 0.9, y: 0.9 },
                { x: 0.1, y: 0.9 },
                { x: 0.5, y: 0.5 }
            ],
            muestras: []
        };
        historialMirada = [];
        miradaSuavizada = null;
        puntosCalibracion = null;
        if (cursorOcular) cursorOcular.style.display = 'none';
        parpadeosRapidos = [];
        cancelar.focus();
        mostrarPuntoCalibracion();
    }

    function detectarCierreOcular(ojoIzquierdo, ojoDerecho, cerradoAnteriormente) {
        var umbral = cerradoAnteriormente ? 0.4 : 0.65;
        return ojoIzquierdo > umbral && ojoDerecho > umbral;
    }

    function mensajeRostroDetectado() {
        if (calibracionActual) {
            return 'Rostro detectado. Mira el punto y haz dos parpadeos para registrarlo.';
        }
        return puntosCalibracion
            ? 'Rostro detectado. Mira a un control y haz dos parpadeos para seleccionarlo.'
            : 'Rostro detectado. Calibra la estimación de mirada para activar la selección.';
    }

    function detectarDobleParpadeo(marcas, ahora) {
        var recientes = marcas.filter(function (marca) {
            return ahora - marca < 1400;
        });
        if (recientes.length && ahora - recientes[recientes.length - 1] < 180) {
            return { marcas: recientes, doble: false, aceptado: false };
        }
        recientes.push(ahora);
        if (recientes.length < 2) {
            return { marcas: recientes, doble: false, aceptado: true };
        }
        return { marcas: [], doble: true, aceptado: true };
    }

    function registrarParpadeo(ahora) {
        var deteccion = detectarDobleParpadeo(parpadeosRapidos, ahora);
        parpadeosRapidos = deteccion.marcas;
        if (!deteccion.aceptado) return;
        if (!deteccion.doble) {
            actualizarEstadoOcular(
                calibracionActual
                    ? 'Parpadeo registrado. Mantén la mirada en el punto y haz otro para calibrar.'
                    : 'Parpadeo registrado. Haz otro dentro de 1,4 segundos para seleccionar.',
                true
            );
            return;
        }

        if (calibracionActual) {
            if (historialMirada.length < 5) {
                actualizarEstadoOcular('Mantén los ojos abiertos y mira el punto un momento; luego repite el doble parpadeo.', true);
                return;
            }

            calibracionActual.muestras.push({
                mirada: medianaMirada(historialMirada.slice(-12)),
                pantalla: calibracionActual.objetivos[calibracionActual.indice]
            });
            historialMirada = [];
            calibracionActual.indice++;
            if (calibracionActual.indice < calibracionActual.objetivos.length) {
                mostrarPuntoCalibracion();
                return;
            }

            puntosCalibracion = crearCalibracion(calibracionActual.muestras);
            var botonCalibrar = calibracionActual.boton;
            calibracionActual.capa.remove();
            calibracionActual = null;
            if (!puntosCalibracion) {
                actualizarEstadoOcular('No se pudo completar la calibración. Comprueba la luz y vuelve a intentarlo.', true);
                botonCalibrar.focus();
                return;
            }

            actualizarEstadoOcular('Calibración lista. La bola estima tu mirada; dos parpadeos seleccionan el control señalado.', true);
            if (botonCalibrar) botonCalibrar.focus();
            return;
        }

        if (!puntosCalibracion) {
            actualizarEstadoOcular('Primero calibra la mirada. La bola no indica que algo esté seleccionado.', true);
            return;
        }
        seleccionarControlOcular();
    }

    function nombreControlOcular(control) {
        var etiqueta = control.getAttribute('aria-label');
        if (!etiqueta && control.labels && control.labels.length) etiqueta = control.labels[0].textContent;
        if (!etiqueta) etiqueta = control.innerText || control.textContent || control.getAttribute('placeholder') || control.title;
        etiqueta = (etiqueta || control.tagName.toLowerCase()).replace(/\s+/g, ' ').trim();
        return etiqueta.slice(0, 80);
    }

    function seleccionarControlOcular() {
        if (!cursorOcular || cursorOcular.style.display === 'none') {
            actualizarEstadoOcular('No hay un control bajo el cursor. Mira a un control y vuelve a hacer doble parpadeo.', true);
            return;
        }
        var objetivo = document.elementFromPoint(
            parseFloat(cursorOcular.style.left),
            parseFloat(cursorOcular.style.top)
        );
        var control = objetivo && objetivo.closest(
            'button, a[href], input:not([type="hidden"]), textarea, select, summary, label, [role="button"], [tabindex]:not([tabindex="-1"])'
        );
        if (!control || control.disabled) {
            actualizarEstadoOcular('No hay un control disponible bajo el cursor. Mira a un control y repite el doble parpadeo.', true);
            return;
        }

        if (elementoSeleccionadoOcular) elementoSeleccionadoOcular.classList.remove('seleccion-ocular');
        if (temporizadorSeleccionOcular) window.clearTimeout(temporizadorSeleccionOcular);
        elementoSeleccionadoOcular = control;
        control.classList.add('seleccion-ocular');
        control.focus();
        actualizarEstadoOcular('Seleccionado: ' + nombreControlOcular(control) + '.', true);
        temporizadorSeleccionOcular = window.setTimeout(function () {
            if (elementoSeleccionadoOcular) elementoSeleccionadoOcular.classList.remove('seleccion-ocular');
            elementoSeleccionadoOcular = null;
            temporizadorSeleccionOcular = 0;
        }, 1200);
        control.click();
    }

    async function iniciarSeguimientoOcular() {
        if (seguimientoActivo || inicioSeguimientoEnCurso) return;
        if (!window.isSecureContext || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            actualizarEstadoOcular('Cámara o contexto seguro no disponible. Usa HTTPS o un navegador compatible.', false);
            return;
        }

        var solicitud = ++solicitudSeguimientoOcular;
        inicioSeguimientoEnCurso = true;
        actualizarEstadoOcular('Solicitando permiso de cámara...', false);

        try {
            var stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } },
                audio: false
            });
            if (solicitud !== solicitudSeguimientoOcular) {
                stream.getTracks().forEach(function (pista) { pista.stop(); });
                return;
            }
            pistaSeguimiento = stream;
            stream.getTracks().forEach(function (pista) {
                pista.addEventListener('ended', function () {
                    if (seguimientoActivo || inicioSeguimientoEnCurso) {
                        detenerSeguimientoOcular();
                        actualizarEstadoOcular('La cámara se desconectó. Activa de nuevo el seguimiento para continuar.', false);
                    }
                }, { once: true });
            });

            videoSeguimiento = document.createElement('video');
            videoSeguimiento.autoplay = true;
            videoSeguimiento.muted = true;
            videoSeguimiento.playsInline = true;
            videoSeguimiento.setAttribute('aria-hidden', 'true');
            videoSeguimiento.style.cssText = 'position:fixed;right:12px;bottom:12px;width:160px;height:120px;object-fit:cover;z-index:9998;border:2px solid #075b82;border-radius:10px;';
            videoSeguimiento.srcObject = stream;
            document.body.appendChild(videoSeguimiento);
            await videoSeguimiento.play();
            if (solicitud !== solicitudSeguimientoOcular) return;

            actualizarEstadoOcular('Cargando modelo local de seguimiento...', false);
            var vision = await import('https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.21/vision_bundle.mjs');
            if (solicitud !== solicitudSeguimientoOcular) return;
            var files = await vision.FilesetResolver.forVisionTasks(
                'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.21/wasm'
            );
            if (solicitud !== solicitudSeguimientoOcular) return;

            var detector = await vision.FaceLandmarker.createFromOptions(files, {
                baseOptions: {
                    modelAssetPath: 'https://storage.googleapis.com/mediapipe-models/face_landmarker/face_landmarker/float16/1/face_landmarker.task',
                    delegate: 'GPU'
                },
                runningMode: 'VIDEO',
                numFaces: 1,
                outputFaceBlendshapes: true,
                outputFacialTransformationMatrixes: false
            });
            if (solicitud !== solicitudSeguimientoOcular) {
                detector.close();
                return;
            }

            detectorSeguimiento = detector;
            cursorOcular = document.createElement('div');
            cursorOcular.className = 'cursor-ocular';
            cursorOcular.setAttribute('aria-hidden', 'true');
            cursorOcular.style.display = 'none';
            document.body.appendChild(cursorOcular);
            inicioSeguimientoEnCurso = false;
            actualizarEstadoOcular('Cámara activa. Calibra la estimación de mirada para activar la selección; la bola por sí sola no selecciona.', true);

            var ultimo = performance.now();
            var procesar = function () {
                if (!seguimientoActivo) return;

                var ahora = performance.now();
                if (detectorSeguimiento && videoSeguimiento && videoSeguimiento.readyState >= 2 && ahora - ultimo >= 60) {
                    ultimo = ahora;
                    try {
                        var resultado = detectorSeguimiento.detectForVideo(videoSeguimiento, ahora);
                        var tieneRostro = resultado.faceLandmarks && resultado.faceLandmarks.length;
                        var categorias = resultado.faceBlendshapes && resultado.faceBlendshapes.length
                            ? resultado.faceBlendshapes[0].categories
                            : [];
                        var ojoIzquierdo = 0;
                        var ojoDerecho = 0;
                        categorias.forEach(function (categoria) {
                            if (categoria.categoryName === 'eyeBlinkLeft') ojoIzquierdo = categoria.score;
                            if (categoria.categoryName === 'eyeBlinkRight') ojoDerecho = categoria.score;
                        });

                        var parpadeo = detectarCierreOcular(ojoIzquierdo, ojoDerecho, parpadeoAnterior);
                        if (parpadeo && !parpadeoAnterior) registrarParpadeo(ahora);
                        parpadeoAnterior = parpadeo;

                        if (!tieneRostro && rostroDetectadoAnteriormente !== false) {
                            actualizarEstadoOcular('No detecto un rostro. Centra la cara y mejora la iluminación.', true);
                        } else if (tieneRostro && rostroDetectadoAnteriormente === false) {
                            actualizarEstadoOcular(mensajeRostroDetectado(), true);
                        }
                        rostroDetectadoAnteriormente = !!tieneRostro;

                        if (tieneRostro && !parpadeo) {
                            var mirada = extraerMirada(resultado.faceLandmarks[0]);
                            if (mirada) {
                                miradaSuavizada = miradaSuavizada
                                    ? { x: miradaSuavizada.x * 0.65 + mirada.x * 0.35, y: miradaSuavizada.y * 0.65 + mirada.y * 0.35 }
                                    : mirada;
                                historialMirada.push(mirada);
                                if (historialMirada.length > 24) historialMirada.shift();

                                var posicion = mapearMirada(miradaSuavizada, puntosCalibracion);
                                if (posicion && cursorOcular) {
                                    cursorOcular.style.left = (window.innerWidth * posicion.x) + 'px';
                                    cursorOcular.style.top = (window.innerHeight * posicion.y) + 'px';
                                    cursorOcular.style.display = 'block';
                                }
                            }
                        } else if (!tieneRostro) {
                            historialMirada = [];
                            miradaSuavizada = null;
                            parpadeoAnterior = false;
                            if (cursorOcular) cursorOcular.style.display = 'none';
                        }
                    } catch (error) {
                        console.error('Error al procesar el seguimiento ocular local.', error);
                        detenerSeguimientoOcular();
                        actualizarEstadoOcular('El seguimiento local se detuvo por un error del detector. Puedes activarlo de nuevo.', false);
                        return;
                    }
                }

                animacionSeguimiento = requestAnimationFrame(procesar);
            };
            animacionSeguimiento = requestAnimationFrame(procesar);
        } catch (error) {
            if (solicitud !== solicitudSeguimientoOcular) return;
            detenerSeguimientoOcular();
            actualizarEstadoOcular(
                error.name === 'NotAllowedError'
                    ? 'Permiso de cámara denegado. Puedes intentarlo de nuevo.'
                    : 'No fue posible iniciar el seguimiento ocular en este navegador. Comprueba cámara, conexión al modelo y consola del navegador.',
                false
            );
        }
    }

    function detenerSeguimientoOcular() {
        solicitudSeguimientoOcular++;
        inicioSeguimientoEnCurso = false;
        seguimientoActivo = false;
        if (animacionSeguimiento) cancelAnimationFrame(animacionSeguimiento);
        animacionSeguimiento = 0;

        if (pistaSeguimiento) {
            pistaSeguimiento.getTracks().forEach(function (pista) {
                pista.stop();
            });
        }
        pistaSeguimiento = null;

        if (detectorSeguimiento && typeof detectorSeguimiento.close === 'function') {
            detectorSeguimiento.close();
        }
        detectorSeguimiento = null;

        if (videoSeguimiento) {
            videoSeguimiento.pause();
            videoSeguimiento.srcObject = null;
            videoSeguimiento.remove();
        }
        videoSeguimiento = null;
        if (cursorOcular) cursorOcular.remove();
        cursorOcular = null;
        if (calibracionActual) {
            calibracionActual.capa.remove();
            calibracionActual = null;
        }
        if (elementoSeleccionadoOcular) elementoSeleccionadoOcular.classList.remove('seleccion-ocular');
        if (temporizadorSeleccionOcular) window.clearTimeout(temporizadorSeleccionOcular);
        elementoSeleccionadoOcular = null;
        temporizadorSeleccionOcular = 0;
        parpadeosRapidos = [];
        historialMirada = [];
        miradaSuavizada = null;
        rostroDetectadoAnteriormente = null;
        puntosCalibracion = null;
        parpadeoAnterior = false;
        agregarControlesCalibracion();
        actualizarEstadoOcular('Seguimiento desactivado.', false);
    }

    agregarControlesCalibracion();
    window.addEventListener('pagehide', detenerSeguimientoOcular);

    function leerTexto(texto) {
        if (!('speechSynthesis' in window) || leerClave(claveLectura, ['1']) !== '1') return;
        window.speechSynthesis.cancel();
        var enunciado = new SpeechSynthesisUtterance(texto);
        enunciado.lang = 'es-MX';
        enunciado.rate = 0.95;
        window.speechSynthesis.speak(enunciado);
    }

    document.addEventListener('click', function (evento) {
        if (leerClave(claveLectura, ['1']) !== '1') return;
        var objetivo = evento.target.closest('a, button, label, h1, h2, h3, p');
        if (objetivo) leerTexto((objetivo.innerText || objetivo.textContent || '').trim());
    });

    window.addEventListener('storage', aplicarPreferencias);

    var botonAbrirCuenta = document.getElementById('abrir-menu-cuenta');
    var dialogoCuenta = document.getElementById('menu-cuenta-dialog');
    var botonCerrarCuenta = document.getElementById('cerrar-menu-cuenta');

    if (botonAbrirCuenta && dialogoCuenta) {
        botonAbrirCuenta.addEventListener('click', function () {
            if (typeof dialogoCuenta.showModal === 'function') {
                dialogoCuenta.showModal();
            } else {
                dialogoCuenta.setAttribute('open', 'open');
            }
        });
    }

    if (botonCerrarCuenta && dialogoCuenta) {
        botonCerrarCuenta.addEventListener('click', function () {
            dialogoCuenta.close();
        });
    }

    if (dialogoCuenta) {
        dialogoCuenta.addEventListener('click', function (evento) {
            var rectangulo = dialogoCuenta.getBoundingClientRect();
            var fuera = evento.clientX < rectangulo.left ||
                evento.clientX > rectangulo.right ||
                evento.clientY < rectangulo.top ||
                evento.clientY > rectangulo.bottom;
            if (fuera) dialogoCuenta.close();
        });
    }
}());