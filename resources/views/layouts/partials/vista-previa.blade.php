{{-- Vista previa del enlace: WhatsApp, Facebook e Instagram muestran esta imagen, titulo y descripcion
     al compartir cualquier pagina de la tienda; al tocarla se abre la pagina. --}}
@php
    $vpTitulo = $title ?? 'Atlantia Store';
    $vpDescripcion = $descripcionVistaPrevia ?? 'Compra en negocios locales de Puerto Barrios y Santo Tomás y recíbelo en tu puerta. Paga en efectivo, transferencia o tarjeta. ¿Tienes un negocio? Vende con nosotros.';
    $vpImagen = $imagenVistaPrevia ?? asset('images/vista-previa.jpg').'?v=1';
@endphp
<meta name="description" content="{{ $vpDescripcion }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Atlantia Store">
<meta property="og:locale" content="es_GT">
<meta property="og:url" content="{{ url()->current() }}">
<meta property="og:title" content="{{ $vpTitulo }}">
<meta property="og:description" content="{{ $vpDescripcion }}">
<meta property="og:image" content="{{ $vpImagen }}">
<meta property="og:image:secure_url" content="{{ $vpImagen }}">
<meta property="og:image:type" content="image/jpeg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="Atlantia Store, tu tienda en línea de Puerto Barrios y Santo Tomás">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $vpTitulo }}">
<meta name="twitter:description" content="{{ $vpDescripcion }}">
<meta name="twitter:image" content="{{ $vpImagen }}">
