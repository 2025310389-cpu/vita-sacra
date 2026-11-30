import math
import os
import re
import secrets
import threading
from typing import Literal

from dotenv import load_dotenv
from detoxify import Detoxify
from fastapi import APIRouter, Depends, Header, HTTPException, status
from pydantic import BaseModel, ConfigDict, Field
from sqlalchemy import text
from sqlalchemy.orm import Session

from database import get_db


load_dotenv()

router = APIRouter(tags=["Moderacion"])

PUNTAJE_REVISION = 0.50
PUNTAJE_ELEVADO = 0.85

_modelo_detoxify = None
_bloqueo_modelo = threading.Lock()


class EvaluacionSolicitud(BaseModel):
    model_config = ConfigDict(str_strip_whitespace=True)

    texto: str = Field(min_length=1, max_length=5000)


class EvaluacionRespuesta(BaseModel):
    decision: Literal["aceptado", "censurado", "pendiente"]
    resultado: Literal["limpio", "marcado", "censurado", "bloqueado"]
    texto_tratado: str
    motivo: str


def _validar_clave_interna(
    clave: str | None = Header(default=None, alias="X-Moderacion-Key")
) -> None:
    clave_configurada = os.getenv("MODERACION_API_KEY", "").strip()

    if len(clave_configurada) < 32:
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail="El servicio de moderacion no esta configurado"
        )

    if (
        not isinstance(clave, str)
        or not clave
        or not secrets.compare_digest(clave, clave_configurada)
    ):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="No se pudo validar la solicitud"
        )


def _consultar_terminos_activos(db: Session) -> list[tuple[str, str]]:
    filas = db.execute(
        text("""
            select expresion, accion
            from terminos_moderacion
            where activo = 1
            order by id_termino
        """)
    ).mappings().all()

    terminos = []

    for fila in filas:
        expresion = fila["expresion"]
        accion = fila["accion"]

        if (
            not isinstance(expresion, str)
            or not expresion.strip()
            or accion not in ("marcar", "censurar", "bloquear")
        ):
            raise RuntimeError(
                "El catalogo de moderacion contiene una regla no valida."
            )

        terminos.append((expresion.strip(), accion))

    return terminos


def _crear_patron(expresion: str) -> re.Pattern:
    return re.compile(
        r"(?<!\w)" + re.escape(expresion) + r"(?!\w)",
        flags=re.IGNORECASE | re.UNICODE
    )


def _obtener_puntaje_toxicidad(texto: str) -> float:
    global _modelo_detoxify

    with _bloqueo_modelo:
        if _modelo_detoxify is None:
            _modelo_detoxify = Detoxify(
                "multilingual",
                device="cpu"
            )

        predicciones = _modelo_detoxify.predict(texto)

    if not isinstance(predicciones, dict):
        raise RuntimeError(
            "El modelo devolvio una respuesta de moderacion no valida."
        )

    puntaje_original = predicciones.get("toxicity")

    if puntaje_original is None:
        raise RuntimeError(
            "El modelo no devolvio el puntaje de toxicidad."
        )

    try:
        puntaje = float(puntaje_original)
    except (TypeError, ValueError, OverflowError) as error:
        raise RuntimeError(
            "El modelo devolvio un puntaje de toxicidad no valido."
        ) from error

    if not math.isfinite(puntaje) or not 0.0 <= puntaje <= 1.0:
        raise RuntimeError(
            "El modelo devolvio un puntaje de toxicidad no valido."
        )

    return puntaje


def _censurar_coincidencias(
    texto: str,
    patrones: list[re.Pattern]
) -> str:
    texto_censurado = texto

    for patron in patrones:
        texto_censurado = patron.sub(
            lambda coincidencia: "".join(
                "*" if caracter.isalnum() else caracter
                for caracter in coincidencia.group(0)
            ),
            texto_censurado
        )

    return texto_censurado


def evaluar_texto(
    db: Session,
    texto_comentario: str
) -> EvaluacionRespuesta:
    texto = texto_comentario.strip()

    if not texto:
        raise ValueError("El comentario no puede estar vacio.")

    terminos = _consultar_terminos_activos(db)
    coincidencias = []

    for expresion, accion in terminos:
        patron = _crear_patron(expresion)

        if patron.search(texto):
            coincidencias.append((expresion, accion, patron))

    if any(accion == "bloquear" for _, accion, _ in coincidencias):
        return EvaluacionRespuesta(
            decision="pendiente",
            resultado="bloqueado",
            texto_tratado=texto,
            motivo=(
                "Coincide con una regla de bloqueo del catalogo; "
                "requiere revision humana."
            )
        )

    if any(accion == "marcar" for _, accion, _ in coincidencias):
        return EvaluacionRespuesta(
            decision="pendiente",
            resultado="marcado",
            texto_tratado=texto,
            motivo=(
                "Coincide con una regla de revision del catalogo; "
                "requiere revision humana."
            )
        )

    puntaje = _obtener_puntaje_toxicidad(texto)

    if puntaje >= PUNTAJE_ELEVADO:
        return EvaluacionRespuesta(
            decision="pendiente",
            resultado="bloqueado",
            texto_tratado=texto,
            motivo=(
                "El modelo detecto toxicidad elevada "
                f"(puntaje {puntaje:.3f}); requiere revision humana."
            )
        )

    if puntaje >= PUNTAJE_REVISION:
        return EvaluacionRespuesta(
            decision="pendiente",
            resultado="marcado",
            texto_tratado=texto,
            motivo=(
                "El modelo detecto posible contenido ofensivo "
                f"(puntaje {puntaje:.3f}); requiere revision humana."
            )
        )

    patrones_censura = [
        patron
        for _, accion, patron in coincidencias
        if accion == "censurar"
    ]

    if patrones_censura:
        return EvaluacionRespuesta(
            decision="censurado",
            resultado="censurado",
            texto_tratado=_censurar_coincidencias(
                texto,
                patrones_censura
            ),
            motivo=(
                "Se censuraron coincidencias del catalogo; "
                "el texto no alcanzo el umbral de revision."
            )
        )

    return EvaluacionRespuesta(
        decision="aceptado",
        resultado="limpio",
        texto_tratado=texto,
        motivo=(
            "El puntaje de toxicidad fue "
            f"{puntaje:.3f}, por debajo del umbral de revision."
        )
    )


@router.post(
    "/evaluar",
    response_model=EvaluacionRespuesta,
    dependencies=[Depends(_validar_clave_interna)]
)
def evaluar_texto_endpoint(
    datos: EvaluacionSolicitud,
    db: Session = Depends(get_db)
) -> EvaluacionRespuesta:
    return evaluar_texto(db, datos.texto)