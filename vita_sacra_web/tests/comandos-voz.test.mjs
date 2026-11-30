import test from 'node:test';
import assert from 'node:assert/strict';
import {
    analizarComandoVoz,
    autorizarNavegacionConCambios,
    resolverCampoVoz,
    resolverSeccionVoz
} from '../Recursos/Scripts/comandos-voz.mjs';

test('parses navigation, field selection, dictation, stop, and cancel commands', function () {
    assert.deepEqual(analizarComandoVoz('Ir a Publicaciones'), { tipo: 'seccion', nombre: 'publicaciones' });
    assert.deepEqual(analizarComandoVoz('SELECCIONAR correo electrónico'), { tipo: 'campo', nombre: 'correo electronico' });
    assert.deepEqual(analizarComandoVoz('dictar'), { tipo: 'dictar' });
    assert.deepEqual(analizarComandoVoz('detener dictado'), { tipo: 'detener' });
    assert.deepEqual(analizarComandoVoz('cancelar'), { tipo: 'cancelar' });
});

test('resolves only unique available sections and explicitly named fields', function () {
    var opciones = [
        { nombre: 'Publicaciones', ruta: '/Funciones/publicaciones.php' },
        { nombre: 'Directorio', ruta: '/Funciones/establecimientos.php' }
    ];
    assert.equal(resolverSeccionVoz('publicaciones', opciones), opciones[0]);
    assert.equal(resolverSeccionVoz('usuarios', opciones), null);
    assert.equal(resolverSeccionVoz('directorio', opciones.concat(opciones[1])), null);

    var correo = { elemento: {}, nombres: ['correo electrónico', 'email'] };
    assert.equal(resolverCampoVoz('email', [correo]), correo);
    assert.equal(resolverCampoVoz('contraseña', [correo]), null);
    assert.equal(resolverCampoVoz('email', [correo, correo]), null);
});

test('does not interpret destructive or sensitive actions as voice commands', function () {
    ['eliminar publicación', 'envía el formulario', 'aceptar', 'pagar'].forEach(function (frase) {
        assert.deepEqual(analizarComandoVoz(frase), { tipo: 'desconocido' });
    });
});

test('requires visible confirmation before voice navigation can leave unsaved input', function () {
    var preguntas = 0;
    assert.equal(autorizarNavegacionConCambios(false, function () { preguntas++; return false; }), true);
    assert.equal(preguntas, 0);
    assert.equal(autorizarNavegacionConCambios(true, function () { preguntas++; return false; }), false);
    assert.equal(autorizarNavegacionConCambios(true, function () { preguntas++; return true; }), true);
    assert.equal(preguntas, 2);
});
