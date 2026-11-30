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
                if (boton.getAttribute('aria-pressed') === 'true') {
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
    var parpadeoAnterior = false;
    var parpadeosRapidos = [];

    function actualizarEstadoOcular(texto, activo) {
        seguimientoActivo = !!activo;
        document.querySelectorAll('.estado-ocular').forEach(function (estado) {
            estado.textContent = texto;
        });
        document.querySelectorAll('[data-accesibilidad="ocular"]').forEach(function (boton) {
            boton.setAttribute('aria-pressed', activo ? 'true' : 'false');
            boton.textContent = activo ? 'Desactivar seguimiento ocular' : 'Activar seguimiento ocular';
        });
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
            '<li>Dos parpadeos seguidos pueden activar el elemento señalado.</li>' +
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

    async function iniciarSeguimientoOcular() {
        if (!window.isSecureContext || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            actualizarEstadoOcular('Cámara o contexto seguro no disponible. Usa HTTPS o un navegador compatible.', false);
            return;
        }

        actualizarEstadoOcular('Solicitando permiso de cámara...', false);

        try {
            var stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } },
                audio: false
            });
            pistaSeguimiento = stream;

            videoSeguimiento = document.createElement('video');
            videoSeguimiento.autoplay = true;
            videoSeguimiento.muted = true;
            videoSeguimiento.playsInline = true;
            videoSeguimiento.setAttribute('aria-hidden', 'true');
            videoSeguimiento.style.cssText = 'position:fixed;right:12px;bottom:12px;width:160px;height:120px;object-fit:cover;z-index:9998;border:2px solid #075b82;border-radius:10px;';
            videoSeguimiento.srcObject = stream;
            document.body.appendChild(videoSeguimiento);
            await videoSeguimiento.play();

            actualizarEstadoOcular('Cargando modelo local de seguimiento...', false);
            var vision = await import('https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.22/vision_bundle.mjs');
            var files = await vision.FilesetResolver.forVisionTasks(
                'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.22/wasm'
            );

            detectorSeguimiento = await vision.FaceLandmarker.createFromOptions(files, {
                baseOptions: {
                    modelAssetPath: 'https://storage.googleapis.com/mediapipe-models/face_landmarker/face_landmarker/float16/1/face_landmarker.task',
                    delegate: 'GPU'
                },
                runningMode: 'VIDEO',
                numFaces: 1,
                outputFaceBlendshapes: true,
                outputFacialTransformationMatrixes: false
            });

            cursorOcular = document.createElement('div');
            cursorOcular.className = 'cursor-ocular';
            cursorOcular.setAttribute('aria-hidden', 'true');
            document.body.appendChild(cursorOcular);
            seguimientoActivo = true;
            actualizarEstadoOcular('Cámara activa. Mira hacia los controles y haz dos parpadeos para seleccionar.', true);

            var ultimo = performance.now();
            var procesar = function () {
                if (!seguimientoActivo || !detectorSeguimiento || videoSeguimiento.readyState < 2) {
                    return;
                }

                var ahora = performance.now();
                if (ahora - ultimo >= 60) {
                    ultimo = ahora;
                    var resultado = detectorSeguimiento.detectForVideo(videoSeguimiento, ahora);

                    if (resultado.faceLandmarks && resultado.faceLandmarks.length) {
                        var puntos = resultado.faceLandmarks[0];
                        var irisIzquierda = puntos[468];
                        var irisDerecha = puntos[473];
                        var esquinaIzquierda = puntos[33];
                        var esquinaDerecha = puntos[263];

                        if (irisIzquierda && irisDerecha && esquinaIzquierda && esquinaDerecha) {
                            var miradaX = ((irisIzquierda.x + irisDerecha.x) / 2 - 0.5);
                            var miradaY = ((irisIzquierda.y + irisDerecha.y) / 2 - 0.5);
                            var x = Math.max(12, Math.min(window.innerWidth - 12, window.innerWidth * (0.5 + miradaX * 2.4)));
                            var y = Math.max(12, Math.min(window.innerHeight - 12, window.innerHeight * (0.5 + miradaY * 2.4)));
                            cursorOcular.style.left = x + 'px';
                            cursorOcular.style.top = y + 'px';
                            cursorOcular.style.transform = 'translate(-50%, -50%)';
                        }
                    }

                    if (resultado.faceBlendshapes && resultado.faceBlendshapes.length) {
                        var categorias = resultado.faceBlendshapes[0].categories;
                        var ojoIzquierdo = 0;
                        var ojoDerecho = 0;

                        categorias.forEach(function (categoria) {
                            if (categoria.categoryName === 'eyeBlinkLeft') ojoIzquierdo = categoria.score;
                            if (categoria.categoryName === 'eyeBlinkRight') ojoDerecho = categoria.score;
                        });

                        var parpadeo = ojoIzquierdo > 0.65 && ojoDerecho > 0.65;
                        if (parpadeo && !parpadeoAnterior) {
                            parpadeosRapidos = parpadeosRapidos.filter(function (marca) {
                                return ahora - marca < 1200;
                            });
                            parpadeosRapidos.push(ahora);

                            if (parpadeosRapidos.length >= 2) {
                                parpadeosRapidos = [];
                                if (cursorOcular) {
                                    var objetivo = document.elementFromPoint(
                                        parseFloat(cursorOcular.style.left),
                                        parseFloat(cursorOcular.style.top)
                                    );
                                    if (objetivo) {
                                        var clicable = objetivo.closest('button, a, input, textarea, summary, label');
                                        if (clicable) clicable.click();
                                    }
                                }
                            }
                        }
                        parpadeoAnterior = parpadeo;
                    }
                }

                animacionSeguimiento = requestAnimationFrame(procesar);
            };
            animacionSeguimiento = requestAnimationFrame(procesar);
        } catch (error) {
            detenerSeguimientoOcular();
            actualizarEstadoOcular(
                error.name === 'NotAllowedError'
                    ? 'Permiso de cámara denegado. Puedes intentarlo de nuevo.'
                    : 'No fue posible iniciar el seguimiento ocular en este navegador.',
                false
            );
        }
    }

    function detenerSeguimientoOcular() {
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

        if (videoSeguimiento) videoSeguimiento.remove();
        videoSeguimiento = null;
        if (cursorOcular) cursorOcular.remove();
        cursorOcular = null;
        parpadeosRapidos = [];
        actualizarEstadoOcular('Seguimiento desactivado.', false);
    }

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