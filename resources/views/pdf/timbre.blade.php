{{--
    Timbre de la Asociación (las firmas se hacen en forma digital).
    Va a la derecha, bajo las firmas y junto al bloque de distribución, para no tapar el espacio
    donde se firma. Se pone justo después de la tabla de firmas; si se pone antes, dompdf corre la
    tabla y el pie del oficio pasa a una segunda página.
    Parámetros: $top = distancia vertical en px desde el final de la tabla de firmas;
    $size = tamaño del timbre en px (por defecto 105).
    Va en posición absoluta para no mover el resto del oficio.
    Si no existe public/img/timbre.png, no se muestra nada.
--}}
@php
    $timbrePath = public_path('img/timbre.png');
    $timbreSize = $size ?? 105;
@endphp
@if (is_file($timbrePath))
    <div style="position: absolute; left: 100%; margin-left: -{{ $timbreSize + 10 }}px; margin-top: {{ $top ?? 0 }}px; width: {{ $timbreSize }}px; height: {{ $timbreSize }}px;"><img src="data:image/png;base64,{{ base64_encode(file_get_contents($timbrePath)) }}" style="width: {{ $timbreSize }}px; height: {{ $timbreSize }}px;"></div>
@endif
