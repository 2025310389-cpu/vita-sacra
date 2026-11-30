import test from 'node:test';
import assert from 'node:assert/strict';
import {
    crearDetectorGestos,
    mapearMirada,
    miradaEstable,
    medianaMirada
} from '../Recursos/Scripts/gestos-ocular.mjs';

function frames(detector, pose, inicio, cantidad, paso) {
    var gesto = null;
    for (var indice = 0; indice < cantidad; indice++) {
        gesto = detector.observar(pose, inicio + indice * paso) || gesto;
    }
    return gesto;
}

test('requires a neutral baseline and a deliberate nod before confirming', function () {
    var detector = crearDetectorGestos();
    frames(detector, { yaw: 0, pitch: 0.5 }, 0, 20, 50);
    assert.equal(detector.observar({ yaw: 0, pitch: 0.57 }, 1100), null);
    assert.equal(detector.observar({ yaw: 0, pitch: 0.5 }, 1400), 'si');
});

test('recognizes a deliberate left-right head shake only after returning to neutral', function () {
    var detector = crearDetectorGestos();
    frames(detector, { yaw: 0, pitch: 0.5 }, 0, 22, 50);
    assert.equal(detector.observar({ yaw: 0.16, pitch: 0.5 }, 1200), null);
    assert.equal(detector.observar({ yaw: -0.16, pitch: 0.5 }, 1450), null);
    assert.equal(detector.observar({ yaw: 0, pitch: 0.5 }, 1700), 'no');
});

test('requires neutral re-arming and ignores invalid face samples', function () {
    var detector = crearDetectorGestos();
    frames(detector, { yaw: 0, pitch: 0.5 }, 0, 20, 50);
    detector.observar({ yaw: 0, pitch: 0.57 }, 1100);
    assert.equal(detector.observar({ yaw: 0, pitch: 0.5 }, 1400), 'si');
    assert.equal(detector.observar({ yaw: 0, pitch: 0.57 }, 1500), null);
    assert.equal(detector.observar(null, 1550), null);
    frames(detector, { yaw: 0, pitch: 0.5 }, 1600, 20, 50);
    assert.equal(detector.observar({ yaw: 0, pitch: 0.57 }, 2700), null);
});

test('accepts stable calibration samples and uses their median', function () {
    var muestras = Array.from({ length: 12 }, function (_, indice) {
        return { x: 0.4 + (indice % 2) * 0.004, y: 0.6 - (indice % 2) * 0.004 };
    });
    assert.equal(miradaEstable(muestras, 0.03), true);
    muestras[11].x = 0.8;
    assert.equal(miradaEstable(muestras, 0.03), false);
    assert.deepEqual(medianaMirada([
        { x: 0.2, y: 0.4 }, { x: 0.3, y: 0.5 }, { x: 0.9, y: 0.9 }
    ]), { x: 0.3, y: 0.5 });
});

test('maps gaze coordinates through calibration and clamps them to the screen margins', function () {
    assert.deepEqual(mapearMirada(
        { x: 0.2, y: 0.4 },
        { x: [2, 0.5, -0.1], y: [-1, 0.5, 0.4] }
    ), { x: 0.5, y: 0.4 });

    assert.deepEqual(mapearMirada(
        { x: 1, y: 1 },
        { x: [1, 0, 0.2], y: [0, 1, -1.2] }
    ), { x: 0.97, y: 0.03 });
});
