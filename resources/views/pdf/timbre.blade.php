{{--
    Timbre de la Asociación sobre las firmas (las firmas se hacen en forma digital).
    Se pone justo después de la tabla de firmas. Parámetro: $top = desplazamiento vertical en px
    (negativo) para subir el timbre hasta quedar sobre las líneas de firma. Si se pone antes de la
    tabla, dompdf corre la tabla y el pie del oficio pasa a una segunda página.
    Si no existe public/img/timbre.png, no se muestra nada.
    El timbre va en posición absoluta para no mover el resto del oficio.
--}}
@php
    $timbrePath = public_path('img/timbre.png');
    $timbreSize = 125;
@endphp
@if (is_file($timbrePath))
    <div style="position: absolute; left: 50%; margin-left: -{{ $timbreSize / 2 }}px; margin-top: {{ $top ?? 0 }}px; width: {{ $timbreSize }}px; height: {{ $timbreSize }}px;"><img src="data:image/png;base64,{{ base64_encode(file_get_contents($timbrePath)) }}" style="width: {{ $timbreSize }}px; height: {{ $timbreSize }}px;"></div>
@endif
