# Tema WordPress Zerion

Tema clásico a medida que integra la web React entregada como una experiencia visual idéntica, pero con rutas y páginas reales de WordPress.

## Instalación

1. En WordPress, entra en **Apariencia → Temas → Añadir nuevo → Subir tema**.
2. Selecciona `zerion-wordpress-theme.zip`, instálalo y actívalo.
3. Al activarse, el tema crea o repara automáticamente todas las páginas necesarias, establece **Inicio** como portada estática y vincula cada URL con su vista correspondiente.
4. Entra en **Apariencia → Zerion** para revisar el estado de las rutas y configurar el email receptor de formularios.
5. En **Ajustes → Enlaces permanentes**, comprueba que esté seleccionada una estructura legible. El tema aplica `/%postname%/` cuando WordPress seguía usando la estructura básica.

## Formularios

- Los formularios de contacto y de solicitud de solución envían datos al endpoint REST propio del tema.
- Cada envío válido se guarda en **Solicitudes** dentro del administrador.
- WordPress intenta enviar una copia al email configurado mediante `wp_mail()`.
- En producción es recomendable configurar SMTP para mejorar la entrega de correo.
- Se incluyen validación, consentimiento, honeypot, tiempo mínimo de cumplimentación, control de origen y límite de frecuencia.

## Rutas y SEO

- Se crean 52 páginas/rutas reales, incluidas las fichas de marketplace, casos, recursos, soluciones y contacto.
- Cada ruta se entrega con HTML prerenderizado; React hidrata después la vista para mantener navegación y comportamiento interactivos.
- Las URLs no usan `#`.
- El tema añade título, descripción, canonical y metadatos sociales cuando no detecta un plugin SEO compatible.
- Las páginas contenedoras técnicas sin contenido propio se marcan como `noindex`.

## Diseño

- En las páginas gestionadas por Zerion no se imprime `the_content()` ni el marcado del editor de bloques.
- Se retiran las hojas de estilo principales de bloques y estilos globales de WordPress para evitar interferencias.
- El admin bar frontal se oculta para que una sesión iniciada no altere la geometría de la interfaz.
- Sora y Outfit se cargan desde Google Fonts.

## Actualización de páginas

Si una ruta se elimina o modifica accidentalmente, usa **Apariencia → Zerion → Crear o reparar todas las páginas**.

## Compatibilidad prevista

- WordPress 6.4 o superior.
- PHP 7.4 o superior.
- No requiere plugins para mostrar la web ni para almacenar formularios.
