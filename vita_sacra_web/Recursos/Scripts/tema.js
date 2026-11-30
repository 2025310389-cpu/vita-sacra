(function () {
    'use strict';

    var urlScriptTema = document.currentScript && document.currentScript.src
        ? document.currentScript.src
        : window.location.href;

    function importarModuloTema(ruta) {
        return import(new URL(ruta, urlScriptTema).href);
    }

    var claveTema = 'vita-sacra-tema';
    var claveDaltonico = 'vita-sacra-daltonico';
    var claveContraste = 'vita-sacra-alto-contraste';
    var claveTexto = 'vita-sacra-texto';
    var claveLectura = 'vita-sacra-lectura';
    var claveDictado = 'vita-sacra-dictado';
    var claveOcular = 'vita-sacra-ocular';
    var cabeceraPreferencias = document.querySelector('.cabecera-global');
    var idPreferenciasUsuario = cabeceraPreferencias
        ? cabeceraPreferencias.getAttribute('data-preferencias-usuario')
        : '';
    var hashCorreoPreferencias = cabeceraPreferencias
        ? cabeceraPreferencias.getAttribute('data-preferencias-correo-hash')
        : '';
    var alcancePreferencias = idPreferenciasUsuario
        ? 'usuario-' + idPreferenciasUsuario
        : cabeceraPreferencias
            ? 'visitante'
            : document.body.getAttribute('data-preferencias-alcance') || 'local';
    var prefijoPreferencias = 'vita-sacra-preferencias-v2:' + alcancePreferencias + ':';
    var botonTema = document.getElementById('cambiarTema');
    var escuchaVozActiva = false;
    var persistenciaPreferencias = null;
    var cargaPersistenciaPreferencias = null;
    var clavesPersistibles = [claveTema, claveDaltonico, claveContraste, claveTexto, claveLectura, claveDictado, claveOcular];

    function clavePreferencias(clave) {
        return persistenciaPreferencias
            ? persistenciaPreferencias.clavePreferencias(alcancePreferencias, clave)
            : prefijoPreferencias + clave;
    }

    function recuperarPreferenciasPendientes() {
        if (!idPreferenciasUsuario || !hashCorreoPreferencias) return;
        if (persistenciaPreferencias) {
            persistenciaPreferencias.migrarPreferenciasPendientes(
                window.localStorage,
                idPreferenciasUsuario,
                hashCorreoPreferencias
            );
            return;
        }
        try {
            var yaTienePreferencias = clavesPersistibles.some(function (clave) {
                return window.localStorage.getItem(clavePreferencias(clave)) !== null;
            });
            var pendiente = 'vita-sacra-preferencias-pendientes:' + hashCorreoPreferencias;
            var serializado = window.localStorage.getItem(pendiente);
            if (!serializado) return;
            if (!yaTienePreferencias) {
                var preferencias = JSON.parse(serializado);
                clavesPersistibles.forEach(function (clave) {
                    if (typeof preferencias[clave] === 'string') {
                        window.localStorage.setItem(clavePreferencias(clave), preferencias[clave]);
                    }
                });
            }
            window.localStorage.removeItem(pendiente);
        } catch (error) {
            // La preferencia sigue siendo opcional si el almacenamiento no está disponible.
        }
    }

    function leerClave(clave, valoresPermitidos) {
        try {
            var valor = window.localStorage.getItem(clavePreferencias(clave));
            if (valor === null && alcancePreferencias === 'acceso') {
                valor = window.localStorage.getItem(clave);
            }
            return valoresPermitidos.indexOf(valor) >= 0 ? valor : null;
        } catch (error) {
            return null;
        }
    }

    function guardarClave(clave, valor) {
        try {
            window.localStorage.setItem(clavePreferencias(clave), valor);
        } catch (error) {
            // El cambio sigue activo durante la página actual.
        }
    }

    function reenviarFormularioLogin(formulario, botonEnvio) {
        formulario.dataset.enviandoPreferencias = 'true';
        if (typeof formulario.requestSubmit === 'function') {
            try {
                formulario.requestSubmit(botonEnvio || undefined);
                return;
            } catch (error) {
                // Continue with the native form submission on older browsers.
            }
        }
        var indicador = document.createElement('input');
        indicador.type = 'hidden';
        indicador.name = 'iniciar_sesion';
        indicador.value = '';
        formulario.appendChild(indicador);
        formulario.submit();
    }

    function guardarPreferenciasPendientes(correo, formulario, botonEnvio) {
        var correoNormalizado = correo.trim().toLowerCase();
        if (!window.crypto || !window.crypto.subtle || !window.TextEncoder || !correoNormalizado) {
            reenviarFormularioLogin(formulario, botonEnvio);
            return;
        }
        var digestCorreo;
        try {
            digestCorreo = window.crypto.subtle.digest(
                'SHA-256',
                new window.TextEncoder().encode(correoNormalizado)
            );
        } catch (error) {
            reenviarFormularioLogin(formulario, botonEnvio);
            return;
        }
        digestCorreo.then(function (digest) {
            var hash = Array.prototype.map.call(new Uint8Array(digest), function (byte) {
                return byte.toString(16).padStart(2, '0');
            }).join('');
            var preferencias = {};
            clavesPersistibles.forEach(function (clave) {
                preferencias[clave] = leerClave(clave, ['0', '1', 'claro', 'oscuro', 'normal', 'grande', 'muy-grande']) || '0';
            });
            return cargaPersistenciaPreferencias.then(function (persistencia) {
                if (persistencia) {
                    persistencia.guardarPreferenciasPendientes(window.localStorage, hash, preferencias);
                    return;
                }
                try {
                    window.localStorage.setItem(
                        'vita-sacra-preferencias-pendientes:' + hash,
                        JSON.stringify(preferencias)
                    );
                } catch (error) {
                    // El acceso continúa aunque las preferencias no puedan guardarse.
                }
            });
        }).catch(function () {
            return null;
        }).then(function () {
            reenviarFormularioLogin(formulario, botonEnvio);
        });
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
            if (accion === 'texto-normal') activo = texto === 'normal';
            if (accion === 'texto-grande') activo = texto === 'grande';
            if (accion === 'texto-muy-grande') activo = texto === 'muy-grande';
            if (accion === 'dictado') activo = escuchaVozActiva;
            if (accion === 'lectura') activo = leerClave(claveLectura, ['1']) === '1';
            boton.setAttribute('aria-pressed', activo ? 'true' : 'false');
            if (accion === 'dictado' && reconocimientoVoz) {
                boton.textContent = escuchaVozActiva
                    ? 'Detener comandos de voz'
                    : leerClave(claveDictado, ['1']) === '1'
                        ? 'Iniciar comandos de voz (preferencia guardada)'
                        : 'Iniciar comandos de voz';
            }
        });
    }

    cargaPersistenciaPreferencias = importarModuloTema('./preferencias-persistencia.mjs').then(function (persistencia) {
        persistenciaPreferencias = persistencia;
        recuperarPreferenciasPendientes();
        aplicarTema(leerClave(claveTema, ['claro', 'oscuro']) || 'claro');
        aplicarPreferencias();
        return persistencia;
    }).catch(function () {
        recuperarPreferenciasPendientes();
        aplicarTema(leerClave(claveTema, ['claro', 'oscuro']) || 'claro');
        aplicarPreferencias();
        return null;
    });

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
                if (escuchaVozActiva) detenerReconocimientoVoz('Dictado detenido. El texto ya insertado se conserva.', true);
                else iniciarReconocimientoVoz();
            } else if (accion === 'ocular') {
                if (inicioSeguimientoEnCurso || boton.getAttribute('aria-pressed') === 'true') {
                    guardarClave(claveOcular, '0');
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
    var utilidadesComandosVoz = null;
    importarModuloTema('./comandos-voz.mjs').then(function (utilidades) {
        utilidadesComandosVoz = utilidades;
    }).catch(function () {
        errorCargaComandosVoz = true;
    });
    var modoDictadoVoz = false;
    var campoDictadoVoz = null;
    var ultimoCampoVozEnfocado = null;
    var temporizadorReinicioVoz = 0;
    var inicioReconocimientoVozEnCurso = false;
    var errorCargaComandosVoz = false;
    var botonDictadoVoz = document.querySelector('[data-accesibilidad="dictado"]');
    var estadoDictadoVoz = null;

    if (botonDictadoVoz) {
        estadoDictadoVoz = document.createElement('p');
        estadoDictadoVoz.id = 'estado-dictado-voz';
        estadoDictadoVoz.className = 'estado-dictado-voz';
        estadoDictadoVoz.setAttribute('role', 'status');
        estadoDictadoVoz.setAttribute('aria-live', 'polite');
        estadoDictadoVoz.textContent = leerClave(claveDictado, ['1']) === '1'
            ? 'Preferencia de voz guardada. El micrófono está apagado; actívalo cuando quieras usarlo.'
            : 'Micrófono apagado. Activa los comandos de voz para empezar; puedes detenerlos en cualquier momento.';
        botonDictadoVoz.insertAdjacentElement('afterend', estadoDictadoVoz);
    }
    document.querySelectorAll('[data-accesibilidad="dictado"]').forEach(function (boton) {
        boton.setAttribute('aria-describedby', 'estado-dictado-voz');
    });

    function campoDictable(campo) {
        return !!campo &&
            /^(INPUT|TEXTAREA)$/i.test(campo.tagName) &&
            !campo.disabled &&
            !campo.readOnly &&
            (campo.tagName.toLowerCase() === 'textarea' ||
                /^(text|email|search|url|tel)$/i.test(campo.type || 'text'));
    }

    function nombresCampoVoz(campo) {
        var nombres = [campo.getAttribute('aria-label'), campo.getAttribute('placeholder'), campo.name, campo.id];
        if (campo.labels) {
            Array.prototype.forEach.call(campo.labels, function (etiqueta) {
                nombres.push(etiqueta.textContent);
            });
        }
        return nombres.filter(Boolean);
    }

    function obtenerCampoDictable(nombre) {
        var campos = Array.prototype.map.call(
            document.querySelectorAll('input:not([type]), input[type="text"], input[type="email"], input[type="search"], input[type="url"], input[type="tel"], textarea'),
            function (campo) {
                return { elemento: campo, nombres: nombresCampoVoz(campo) };
            }
        );
        var resuelto = utilidadesComandosVoz &&
            utilidadesComandosVoz.resolverCampoVoz(nombre, campos);
        return resuelto && campoDictable(resuelto.elemento) ? resuelto.elemento : null;
    }

    function obtenerSeccionVoz(nombre) {
        var enlacesNavegacion = Array.prototype.map.call(
            document.querySelectorAll('nav.navegacion-global a[href]'),
            function (enlace) {
                return { nombre: enlace.textContent, elemento: enlace };
            }
        );
        var resuelto = utilidadesComandosVoz &&
            utilidadesComandosVoz.resolverSeccionVoz(nombre, enlacesNavegacion);
        if (resuelto) return resuelto.elemento;
        var enlacesContenido = Array.prototype.map.call(
            document.querySelectorAll('main a[href]'),
            function (enlace) {
                return { nombre: enlace.textContent, elemento: enlace };
            }
        );
        resuelto = utilidadesComandosVoz &&
            utilidadesComandosVoz.resolverSeccionVoz(nombre, enlacesContenido);
        return resuelto ? resuelto.elemento : null;
    }

    function actualizarEstadoDictado(texto) {
        if (estadoDictadoVoz) estadoDictadoVoz.textContent = texto;
    }

    function actualizarBotonDictado() {
        document.querySelectorAll('[data-accesibilidad="dictado"]').forEach(function (boton) {
            boton.setAttribute('aria-pressed', escuchaVozActiva ? 'true' : 'false');
            boton.textContent = reconocimientoVoz
                ? escuchaVozActiva
                    ? 'Detener comandos de voz'
                    : leerClave(claveDictado, ['1']) === '1'
                        ? 'Iniciar comandos de voz (preferencia guardada)'
                        : 'Iniciar comandos de voz'
                : 'Comandos de voz no disponibles';
            boton.disabled = !reconocimientoVoz;
        });
    }

    function detenerReconocimientoVoz(mensaje, guardarComoApagado) {
        escuchaVozActiva = false;
        inicioReconocimientoVozEnCurso = false;
        modoDictadoVoz = false;
        campoDictadoVoz = null;
        if (temporizadorReinicioVoz) window.clearTimeout(temporizadorReinicioVoz);
        temporizadorReinicioVoz = 0;
        if (reconocimientoVoz) {
            try {
                reconocimientoVoz.stop();
            } catch (error) {
                // Puede haberse detenido por el navegador.
            }
        }
        if (guardarComoApagado) guardarClave(claveDictado, '0');
        actualizarBotonDictado();
        if (mensaje) actualizarEstadoDictado(mensaje);
    }

    function insertarTextoDictado(texto) {
        var campo = campoDictadoVoz || (campoDictable(document.activeElement) ? document.activeElement : null);
        if (!campo) {
            modoDictadoVoz = false;
            actualizarEstadoDictado('No hay un campo seleccionado. Di “seleccionar” y el nombre del campo, o enfócalo, y vuelve a decir “dictar”.');
            return;
        }
        var inicio = typeof campo.selectionStart === 'number' ? campo.selectionStart : campo.value.length;
        var fin = typeof campo.selectionEnd === 'number' ? campo.selectionEnd : inicio;
        var separador = campo.value && inicio > 0 && !/\s$/.test(campo.value.slice(0, inicio)) ? ' ' : '';
        campo.value = campo.value.slice(0, inicio) + separador + texto + campo.value.slice(fin);
        var posicion = inicio + separador.length + texto.length;
        if (typeof campo.setSelectionRange === 'function') {
            try {
                campo.setSelectionRange(posicion, posicion);
            } catch (error) {
                // Algunos tipos de input no admiten selección de texto.
            }
        }
        campo.dispatchEvent(new Event('input', { bubbles: true }));
        actualizarEstadoDictado('Dictando en ' + (nombresCampoVoz(campo)[0] || 'el campo seleccionado') + '. Di “detener dictado” para parar.');
    }

    function procesarComandoVoz(texto) {
        var comando = utilidadesComandosVoz.analizarComandoVoz(texto);
        if (comando.tipo === 'detener' || comando.tipo === 'cancelar') {
            detenerReconocimientoVoz(
                comando.tipo === 'cancelar' ? 'Comando cancelado. El texto ya insertado se conserva.' : 'Dictado detenido. El texto ya insertado se conserva.',
                true
            );
            return true;
        }
        if (comando.tipo === 'campo') {
            var campo = obtenerCampoDictable(comando.nombre);
            if (!campo) {
                actualizarEstadoDictado('No encontré un campo de texto único llamado “' + comando.nombre + '”.');
                return true;
            }
            campoDictadoVoz = campo;
            campo.focus();
            actualizarEstadoDictado('Campo seleccionado. Di “dictar” para empezar a insertar texto; no se enviará el formulario.');
            return true;
        }
        if (comando.tipo === 'seccion') {
            var enlace = obtenerSeccionVoz(comando.nombre);
            if (!enlace) {
                actualizarEstadoDictado('No encontré una sección disponible llamada “' + comando.nombre + '”.');
                return true;
            }
            var destino = new URL(enlace.href, window.location.href);
            if (destino.origin !== window.location.origin) {
                actualizarEstadoDictado('Solo se permite navegar a secciones de Vita Sacra.');
                return true;
            }
            var hayCambiosSinGuardar = !!formularioSinGuardar();
            var navegacionAutorizada = utilidadesComandosVoz.autorizarNavegacionConCambios(
                hayCambiosSinGuardar,
                function () {
                    return window.confirm('Hay cambios sin guardar. ¿Quieres abandonar esta página y perderlos?');
                }
            );
            if (!navegacionAutorizada) {
                actualizarEstadoDictado('Navegación cancelada. La página y los cambios del formulario se conservan.');
                return true;
            }
            detenerReconocimientoVoz('Sección seleccionada: ' + enlace.textContent.trim() + '.', false);
            enlace.focus();
            window.location.assign(destino.href);
            return true;
        }
        if (comando.tipo === 'dictar') {
            campoDictadoVoz = campoDictadoVoz || (campoDictable(document.activeElement) ? document.activeElement : ultimoCampoVozEnfocado);
            if (!campoDictable(campoDictadoVoz)) {
                modoDictadoVoz = false;
                actualizarEstadoDictado('Para dictar, enfoca un campo de texto o di “seleccionar” y su nombre. El micrófono sigue activo para comandos.');
                return true;
            }
            modoDictadoVoz = true;
            actualizarEstadoDictado('Dictando en ' + (nombresCampoVoz(campoDictadoVoz)[0] || 'el campo seleccionado') + '. Di “detener dictado” para parar.');
            return true;
        }
        return false;
    }

    function esComandoVozExplicito(texto, comando) {
        if (['detener', 'cancelar', 'dictar', 'campo'].indexOf(comando.tipo) >= 0) return true;
        var frase = utilidadesComandosVoz.normalizarComando(texto);
        return /^(?:ir a|navegar a|abrir|entrar a)\s+/.test(frase);
    }

    function iniciarReconocimientoVoz() {
        if (!reconocimientoVoz || escuchaVozActiva || inicioReconocimientoVozEnCurso) return;
        if (!utilidadesComandosVoz) {
            actualizarEstadoDictado(errorCargaComandosVoz
                ? 'No fue posible cargar los comandos de voz en este navegador.'
                : 'Los comandos aún se están preparando. Toca de nuevo para activar el micrófono.');
            return;
        }
        modoDictadoVoz = false;
        campoDictadoVoz = null;
        guardarClave(claveDictado, '1');
        inicioReconocimientoVozEnCurso = true;
        actualizarEstadoDictado('Solicitando permiso del micrófono al navegador...');
        try {
            reconocimientoVoz.start();
        } catch (error) {
            inicioReconocimientoVozEnCurso = false;
            actualizarEstadoDictado('No se pudo iniciar el micrófono. Comprueba el permiso del navegador e inténtalo de nuevo.');
        }
    }

    if (reconocimientoVoz) {
        reconocimientoVoz.lang = 'es-MX';
        reconocimientoVoz.continuous = true;
        reconocimientoVoz.interimResults = false;

        reconocimientoVoz.onstart = function () {
            inicioReconocimientoVozEnCurso = false;
            escuchaVozActiva = true;
            actualizarBotonDictado();
            actualizarEstadoDictado('Escuchando comandos. Di una sección, “seleccionar” y un campo, o “dictar”. El navegador reconoce la voz; Vita Sacra no graba ni guarda audio.');
        };
        reconocimientoVoz.onresult = function (evento) {
            for (var indice = evento.resultIndex; indice < evento.results.length; indice++) {
                if (!evento.results[indice].isFinal) continue;
                var texto = evento.results[indice][0].transcript.trim();
                if (!texto) continue;
                var comando = utilidadesComandosVoz.analizarComandoVoz(texto);
                if (!modoDictadoVoz) {
                    if (!procesarComandoVoz(texto)) {
                        actualizarEstadoDictado('No reconocí ese comando. Di el nombre de una sección, “seleccionar” y un campo, o “dictar”.');
                    }
                    continue;
                }
                if (esComandoVozExplicito(texto, comando) && procesarComandoVoz(texto)) continue;
                insertarTextoDictado(texto);
            }
        };
        reconocimientoVoz.onerror = function (evento) {
            inicioReconocimientoVozEnCurso = false;
            escuchaVozActiva = false;
            modoDictadoVoz = false;
            actualizarBotonDictado();
            var mensajes = {
                'not-allowed': 'Permiso del micrófono denegado. Habilítalo en el navegador y activa los comandos de nuevo.',
                'service-not-allowed': 'El navegador no permitió usar el reconocimiento de voz.',
                'audio-capture': 'No se encontró un micrófono disponible.',
                'no-speech': 'No se detectó voz. Activa los comandos para volver a intentarlo.'
            };
            actualizarEstadoDictado(mensajes[evento.error] || 'El reconocimiento de voz falló. Puedes activarlo de nuevo.');
        };
        reconocimientoVoz.onend = function () {
            if (!escuchaVozActiva) return;
            temporizadorReinicioVoz = window.setTimeout(function () {
                temporizadorReinicioVoz = 0;
                if (!escuchaVozActiva) return;
                try {
                    reconocimientoVoz.start();
                } catch (error) {
                    detenerReconocimientoVoz('El micrófono se detuvo. Activa los comandos de voz para reintentar.', false);
                }
            }, 250);
        };
    } else {
        document.querySelectorAll('[data-accesibilidad="dictado"]').forEach(function (boton) {
            boton.disabled = true;
            boton.textContent = 'Comandos de voz no disponibles';
        });
        actualizarEstadoDictado('Este navegador no admite reconocimiento de voz.');
    }
    actualizarBotonDictado();

    document.addEventListener('focusin', function (evento) {
        if (campoDictable(evento.target)) ultimoCampoVozEnfocado = evento.target;
    });

    var formularioLoginPreferencias = document.querySelector('form button[name="iniciar_sesion"]');
    if (formularioLoginPreferencias) {
        formularioLoginPreferencias = formularioLoginPreferencias.closest('form');
        formularioLoginPreferencias.addEventListener('submit', function (evento) {
            if (
                alcancePreferencias !== 'acceso' ||
                formularioLoginPreferencias.dataset.enviandoPreferencias === 'true'
            ) return;
            var campoCorreo = formularioLoginPreferencias.querySelector('[name="correo"]');
            if (!campoCorreo || !campoCorreo.value.trim()) return;
            evento.preventDefault();
            var botonEnvio = evento.submitter || formularioLoginPreferencias.querySelector('[name="iniciar_sesion"]');
            guardarPreferenciasPendientes(campoCorreo.value, formularioLoginPreferencias, botonEnvio);
        });
    }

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
    var detectorGestosOculares = null;
    var utilidadesGestosOculares = null;
    var ojosAbiertosConsecutivos = 0;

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
                    : leerClave(claveOcular, ['1']) === '1'
                        ? 'Activar seguimiento ocular (preferencia guardada)'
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
            instrucciones.textContent = 'Requiere activar la cámara con consentimiento. Mantén la mirada estable en cada punto y haz dos parpadeos para registrarlo.';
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
            '<p>La cámara estima la mirada y algunos movimientos de cabeza en este dispositivo. No es un control clínico ni preciso; la iluminación, la cámara y la postura pueden afectar los resultados.</p>' +
            '<ul>' +
            '<li>Las imágenes, el rostro, el iris, los puntos faciales y la estimación de mirada se procesan solo de forma local y temporal; no se guardan ni se envían.</li>' +
            '<li>El modelo se descarga para funcionar en el navegador. No se usa audio.</li>' +
            '<li>Calibra en esta página. Mantén la cabeza cómoda y neutra al terminar: dos parpadeos seleccionan el control señalado, asentir deliberadamente lo confirma y negar deliberadamente cancela o vuelve.</li>' +
            '<li>La preferencia puede guardarse, pero la cámara nunca se inicia sola: tendrás que aceptar este consentimiento cada vez. Al desactivarla o salir de la página se detienen la cámara y el modelo.</li>' +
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
            guardarClave(claveOcular, '1');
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

    function mostrarPuntoCalibracion() {
        if (!calibracionActual) return;
        var objetivo = calibracionActual.objetivos[calibracionActual.indice];
        calibracionActual.punto.style.left = (objetivo.x * 100) + '%';
        calibracionActual.punto.style.top = (objetivo.y * 100) + '%';
        actualizarEstadoOcular(
            'Calibración ' + (calibracionActual.indice + 1) + ' de ' +
            calibracionActual.objetivos.length + ': mantén la mirada en el punto y haz dos parpadeos cuando esté estable.',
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
                { x: 0.5, y: 0.1 },
                { x: 0.9, y: 0.1 },
                { x: 0.9, y: 0.5 },
                { x: 0.9, y: 0.9 },
                { x: 0.5, y: 0.9 },
                { x: 0.1, y: 0.9 },
                { x: 0.1, y: 0.5 },
                { x: 0.5, y: 0.5 }
            ],
            muestras: []
        };
        historialMirada = [];
        miradaSuavizada = null;
        puntosCalibracion = null;
        if (detectorGestosOculares) detectorGestosOculares.restablecer();
        ojosAbiertosConsecutivos = 0;
        if (cursorOcular) cursorOcular.style.display = 'none';
        parpadeosRapidos = [];
        cancelar.focus();
        mostrarPuntoCalibracion();
    }

    function detectarCierreOcular(ojoIzquierdo, ojoDerecho, cerradoAnteriormente) {
        var umbral = cerradoAnteriormente ? 0.4 : 0.65;
        return ojoIzquierdo > umbral && ojoDerecho > umbral;
    }

    function extraerPoseCabeza(puntos) {
        var ojoIzquierdo = puntos[33];
        var ojoDerecho = puntos[263];
        var nariz = puntos[1];
        var barbilla = puntos[152];
        if (![ojoIzquierdo, ojoDerecho, nariz, barbilla].every(puntoValido)) return null;

        var centroOjosX = (ojoIzquierdo.x + ojoDerecho.x) / 2;
        var centroOjosY = (ojoIzquierdo.y + ojoDerecho.y) / 2;
        var anchoOjos = Math.abs(ojoDerecho.x - ojoIzquierdo.x);
        var altoRostro = barbilla.y - centroOjosY;
        if (anchoOjos < 0.03 || Math.abs(altoRostro) < 0.04) return null;

        return {
            yaw: (nariz.x - centroOjosX) / anchoOjos,
            pitch: (nariz.y - centroOjosY) / altoRostro
        };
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
                actualizarEstadoOcular('Mantén la mirada estable en el punto durante un momento y vuelve a hacer dos parpadeos.', true);
                return;
            }
            var muestrasEstables = historialMirada.slice(-12);
            if (!utilidadesGestosOculares || !utilidadesGestosOculares.miradaEstable(muestrasEstables, 0.045)) {
                actualizarEstadoOcular('La mirada aún se mueve demasiado. Mantén los ojos abiertos y enfoca el punto antes de repetir.', true);
                return;
            }

            calibracionActual.muestras.push({
                mirada: utilidadesGestosOculares.medianaMirada(muestrasEstables),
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

            if (detectorGestosOculares) detectorGestosOculares.restablecer();
            actualizarEstadoOcular('Calibración lista. Mantén la cabeza neutra un momento; dos parpadeos seleccionan, asentir confirma y negar cancela o vuelve.', true);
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
        elementoSeleccionadoOcular = control;
        control.classList.add('seleccion-ocular');
        if (cursorOcular) cursorOcular.setAttribute('data-state', 'seleccionado');
        control.focus();
        actualizarEstadoOcular('Seleccionado: ' + nombreControlOcular(control) + '. Asiente deliberadamente para confirmar; niega para cancelar o volver.', true);
    }

    function limpiarSeleccionOcular() {
        if (!elementoSeleccionadoOcular) return false;
        elementoSeleccionadoOcular.classList.remove('seleccion-ocular');
        elementoSeleccionadoOcular = null;
        if (cursorOcular) cursorOcular.removeAttribute('data-state');
        return true;
    }

    function confirmarSeleccionOcular() {
        if (!elementoSeleccionadoOcular) {
            actualizarEstadoOcular('Asentimiento detectado. Primero selecciona un control con dos parpadeos.', true);
            return;
        }
        var control = elementoSeleccionadoOcular;
        limpiarSeleccionOcular();
        if (!control.isConnected || control.disabled) {
            actualizarEstadoOcular('El control seleccionado ya no está disponible. Vuelve a señalarlo con la mirada.', true);
            return;
        }
        actualizarEstadoOcular('Confirmado: ' + nombreControlOcular(control) + '.', true);
        control.click();
    }

    function formularioSinGuardar() {
        return document.querySelector('form[data-gesto-ocular-sucio="true"]');
    }

    function cancelarOcularContextualmente() {
        if (calibracionActual) {
            cancelarCalibracionOcular();
            return;
        }
        if (limpiarSeleccionOcular()) {
            actualizarEstadoOcular('Selección cancelada. Mira a otro control o niega de nuevo para volver.', true);
            return;
        }

        var dialogo = document.querySelector('dialog[open], [role="dialog"][aria-modal="true"]');
        var cancelar = dialogo && Array.prototype.find.call(
            dialogo.querySelectorAll('button, [role="button"], input[type="button"], input[type="submit"]'),
            function (control) {
                var texto = nombreControlOcular(control).toLowerCase();
                return /cancel|volver|regresar|cerrar|descartar|no,/.test(texto) &&
                    !/no cancelar|no cerrar/.test(texto);
            }
        );
        var sucio = formularioSinGuardar();
        if (sucio && !window.confirm('Hay cambios sin guardar. ¿Quieres continuar y arriesgarte a perderlos?')) {
            actualizarEstadoOcular('Se conservan los cambios sin guardar.', true);
            return;
        }
        if (cancelar && !cancelar.disabled) {
            cancelar.click();
            actualizarEstadoOcular('Acción cancelada.', true);
            return;
        }
        if (dialogo && typeof dialogo.close === 'function') {
            dialogo.close();
            actualizarEstadoOcular('Ventana cerrada.', true);
            return;
        }
        if (window.history.length > 1) {
            window.history.back();
            actualizarEstadoOcular('Volviendo a la página anterior.', true);
            return;
        }
        actualizarEstadoOcular('No hay una acción pendiente ni una página anterior a la que volver.', true);
    }

    document.addEventListener('input', function (evento) {
        var formulario = evento.target && evento.target.closest && evento.target.closest('form');
        if (formulario) formulario.setAttribute('data-gesto-ocular-sucio', 'true');
    });
    document.addEventListener('change', function (evento) {
        var formulario = evento.target && evento.target.closest && evento.target.closest('form');
        if (formulario) formulario.setAttribute('data-gesto-ocular-sucio', 'true');
    });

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
            videoSeguimiento.style.cssText = 'position:fixed;right:12px;bottom:12px;width:160px;height:120px;object-fit:cover;z-index:9998;border:2px solid #075b82;border-radius:10px;pointer-events:none;';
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

            utilidadesGestosOculares = await importarModuloTema('./gestos-ocular.mjs');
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
            detectorGestosOculares = utilidadesGestosOculares.crearDetectorGestos();
            ojosAbiertosConsecutivos = 0;
            cursorOcular = document.createElement('div');
            cursorOcular.className = 'cursor-ocular';
            cursorOcular.setAttribute('aria-hidden', 'true');
            cursorOcular.style.display = 'none';
            document.body.appendChild(cursorOcular);
            inicioSeguimientoEnCurso = false;
            actualizarEstadoOcular('Cámara activa. Calibra la mirada; dos parpadeos seleccionan, asentir confirma y negar cancela o vuelve.', true);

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
                        var ojosAbiertos = ojoIzquierdo < 0.35 && ojoDerecho < 0.35;
                        var ojosNeutralesAntes = ojosAbiertosConsecutivos >= 8;
                        if (ojosAbiertos) ojosAbiertosConsecutivos++;
                        else ojosAbiertosConsecutivos = 0;
                        if (
                            parpadeo && !parpadeoAnterior && ojosNeutralesAntes &&
                            (calibracionActual || puntosCalibracion)
                        ) {
                            registrarParpadeo(ahora);
                        }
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
                                historialMirada.push(mirada);
                                if (historialMirada.length > 24) historialMirada.shift();
                                var miradaFiltrada = utilidadesGestosOculares
                                    ? utilidadesGestosOculares.medianaMirada(historialMirada.slice(-5))
                                    : mirada;
                                miradaSuavizada = miradaSuavizada
                                    ? { x: miradaSuavizada.x * 0.65 + miradaFiltrada.x * 0.35, y: miradaSuavizada.y * 0.65 + miradaFiltrada.y * 0.35 }
                                    : miradaFiltrada;

                                var posicion = utilidadesGestosOculares.mapearMirada(miradaSuavizada, puntosCalibracion);
                                if (posicion && cursorOcular) {
                                    var siguienteX = window.innerWidth * posicion.x;
                                    var siguienteY = window.innerHeight * posicion.y;
                                    var actualX = parseFloat(cursorOcular.style.left);
                                    var actualY = parseFloat(cursorOcular.style.top);
                                    if (!Number.isFinite(actualX) || Math.abs(siguienteX - actualX) >= 4) {
                                        cursorOcular.style.left = siguienteX + 'px';
                                    }
                                    if (!Number.isFinite(actualY) || Math.abs(siguienteY - actualY) >= 4) {
                                        cursorOcular.style.top = siguienteY + 'px';
                                    }
                                    cursorOcular.style.display = 'block';
                                }
                            }
                            if (detectorGestosOculares && puntosCalibracion && !calibracionActual) {
                                var gesto = detectorGestosOculares.observar(
                                    extraerPoseCabeza(resultado.faceLandmarks[0]),
                                    ahora
                                );
                                if (gesto === 'si') confirmarSeleccionOcular();
                                if (gesto === 'no') cancelarOcularContextualmente();
                            }
                        } else if (!tieneRostro) {
                            historialMirada = [];
                            miradaSuavizada = null;
                            parpadeoAnterior = false;
                            ojosAbiertosConsecutivos = 0;
                            if (detectorGestosOculares) detectorGestosOculares.restablecer();
                            if (cursorOcular) cursorOcular.style.display = 'none';
                        } else if (detectorGestosOculares && puntosCalibracion && !calibracionActual) {
                            detectorGestosOculares.observar(null, ahora);
                        }
                    } catch (error) {
                        console.error('Error al procesar el seguimiento ocular local.', error);
                        var limpiezaCompleta = false;
                        try {
                            limpiezaCompleta = detenerSeguimientoOcular();
                        } catch (errorLimpieza) {
                            console.error('No fue posible completar la limpieza del seguimiento ocular.', errorLimpieza);
                        } finally {
                            seguimientoActivo = false;
                            inicioSeguimientoEnCurso = false;
                            actualizarEstadoOcular(
                                limpiezaCompleta
                                    ? 'El detector falló; la cámara y el modelo se detuvieron. Puedes activarlos de nuevo.'
                                    : 'El detector falló y el seguimiento se detuvo, pero no se pudo confirmar toda la limpieza. Comprueba el indicador de cámara del navegador.',
                                false
                            );
                        }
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
        var limpiezaCompleta = true;
        solicitudSeguimientoOcular++;
        inicioSeguimientoEnCurso = false;
        seguimientoActivo = false;
        if (animacionSeguimiento) {
            try {
                cancelAnimationFrame(animacionSeguimiento);
            } catch (error) {
                console.error('No fue posible cancelar el ciclo de seguimiento.', error);
            }
        }
        animacionSeguimiento = 0;

        if (pistaSeguimiento) {
            var pistas = [];
            try {
                pistas = pistaSeguimiento.getTracks();
            } catch (error) {
                console.error('No fue posible enumerar las pistas de la cámara.', error);
                try {
                    pistas = pistaSeguimiento.getVideoTracks();
                } catch (errorAlternativo) {
                    console.error('No fue posible enumerar la pista de video alternativa.', errorAlternativo);
                    limpiezaCompleta = false;
                }
            }
            if (pistas && typeof pistas.forEach === 'function') {
                if (!pistas.length) limpiezaCompleta = false;
                pistas.forEach(function (pista) {
                    try {
                        pista.stop();
                    } catch (error) {
                        limpiezaCompleta = false;
                        console.error('No fue posible detener una pista de la cámara.', error);
                    }
                });
            } else {
                limpiezaCompleta = false;
            }
        }
        pistaSeguimiento = null;

        if (detectorSeguimiento && typeof detectorSeguimiento.close === 'function') {
            try {
                detectorSeguimiento.close();
            } catch (error) {
                limpiezaCompleta = false;
                console.error('No fue posible cerrar el modelo local de seguimiento.', error);
            }
        }
        detectorSeguimiento = null;

        if (videoSeguimiento) {
            try {
                videoSeguimiento.pause();
            } catch (error) {
                limpiezaCompleta = false;
                console.error('No fue posible pausar la vista local de cámara.', error);
            }
            try {
                videoSeguimiento.srcObject = null;
                videoSeguimiento.remove();
            } catch (error) {
                limpiezaCompleta = false;
                console.error('No fue posible retirar la vista local de cámara.', error);
            }
        }
        videoSeguimiento = null;
        if (cursorOcular) {
            try {
                cursorOcular.remove();
            } catch (error) {
                console.error('No fue posible retirar el cursor ocular.', error);
            }
        }
        cursorOcular = null;
        if (calibracionActual) {
            try {
                calibracionActual.capa.remove();
            } catch (error) {
                console.error('No fue posible retirar la capa de calibración.', error);
            }
            calibracionActual = null;
        }
        if (elementoSeleccionadoOcular) {
            try {
                elementoSeleccionadoOcular.classList.remove('seleccion-ocular');
            } catch (error) {
                console.error('No fue posible limpiar el control ocular seleccionado.', error);
            }
        }
        elementoSeleccionadoOcular = null;
        parpadeosRapidos = [];
        historialMirada = [];
        miradaSuavizada = null;
        rostroDetectadoAnteriormente = null;
        detectorGestosOculares = null;
        ojosAbiertosConsecutivos = 0;
        puntosCalibracion = null;
        parpadeoAnterior = false;
        agregarControlesCalibracion();
        actualizarEstadoOcular('Seguimiento desactivado.', false);
        return limpiezaCompleta;
    }

    agregarControlesCalibracion();
    actualizarEstadoOcular('Seguimiento desactivado. La cámara solo se activa después de tu consentimiento.', false);
    window.addEventListener('pagehide', detenerSeguimientoOcular);
    window.addEventListener('pagehide', function () {
        detenerReconocimientoVoz('Micrófono apagado al salir de la página.', false);
    });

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