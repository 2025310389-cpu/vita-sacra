import test from 'node:test';
import assert from 'node:assert/strict';
import {
    clavePreferencias,
    guardarPreferenciasPendientes,
    migrarPreferenciasPendientes
} from '../Recursos/Scripts/preferencias-persistencia.mjs';

function crearAlmacenamiento() {
    var valores = new Map();
    return {
        getItem: function (clave) {
            return valores.has(clave) ? valores.get(clave) : null;
        },
        setItem: function (clave, valor) {
            valores.set(clave, String(valor));
        },
        removeItem: function (clave) {
            valores.delete(clave);
        },
        claves: function () {
            return Array.from(valores.keys());
        }
    };
}

test('hands login preferences only to the matching account and keeps other scopes isolated', function () {
    var almacenamiento = crearAlmacenamiento();
    var correoHashA = 'hash-cuenta-a';
    guardarPreferenciasPendientes(almacenamiento, correoHashA, {
        'vita-sacra-tema': 'oscuro',
        'vita-sacra-texto': 'grande',
        'vita-sacra-ocular': '1',
        gazeSamples: [{ x: 0.4, y: 0.6 }],
        cameraFrames: ['frame'],
        faceLandmarks: [{ x: 0.3, y: 0.5 }],
        irisData: [{ x: 0.4, y: 0.6 }],
        audioRecording: 'audio',
        cameraActive: true,
        microphoneActive: true
    });

    var migracionA = migrarPreferenciasPendientes(almacenamiento, '101', correoHashA);
    assert.equal(migracionA.migradas, true);
    assert.equal(almacenamiento.getItem(clavePreferencias('usuario-101', 'vita-sacra-tema')), 'oscuro');
    assert.equal(almacenamiento.getItem(clavePreferencias('usuario-101', 'vita-sacra-ocular')), '1');
    assert.equal(almacenamiento.getItem('vita-sacra-preferencias-pendientes:' + correoHashA), null);

    assert.deepEqual(migrarPreferenciasPendientes(almacenamiento, '202', correoHashA), {
        migradas: false,
        preferencias: {}
    });
    assert.equal(almacenamiento.getItem(clavePreferencias('usuario-202', 'vita-sacra-tema')), null);
    assert.equal(almacenamiento.getItem(clavePreferencias('visitante', 'vita-sacra-tema')), null);

    var claves = almacenamiento.claves();
    assert.equal(claves.some(function (clave) {
        return /gaze|face|iris|camera|audio|microphone/i.test(clave);
    }), false);
});

test('keeps existing account preferences instead of overwriting them with login state', function () {
    var almacenamiento = crearAlmacenamiento();
    var hash = 'hash-cuenta';
    almacenamiento.setItem(clavePreferencias('usuario-303', 'vita-sacra-tema'), 'claro');
    guardarPreferenciasPendientes(almacenamiento, hash, { 'vita-sacra-tema': 'oscuro' });

    var migracion = migrarPreferenciasPendientes(almacenamiento, '303', hash);
    assert.equal(migracion.migradas, false);
    assert.equal(almacenamiento.getItem(clavePreferencias('usuario-303', 'vita-sacra-tema')), 'claro');
    assert.equal(almacenamiento.getItem('vita-sacra-preferencias-pendientes:' + hash), null);
});
