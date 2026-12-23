---
id: channel-notifications.panel.overview
title: 'Notificaciones a canales: cómo funcionan'
summary: Qué anuncia el módulo en Telegram, Discord, Slack y WhatsApp, cuándo lo hace y quién puede configurarlo.
category: site-settings
audience: panel
order: 60
featured: true
keywords: [datos personales, privacidad, borrar, teléfonos, notificaciones, canales, avisos, anunciar, anuncio, difundir, redes, telegram, discord, slack, whatsapp, grupo, bot, webhook, publicar, cómo funciona, introducción, qué es]
related: [channel-notifications.panel.telegram, channel-notifications.panel.discord-slack, channel-notifications.panel.whatsapp, channel-notifications.panel.templates, channel-notifications.panel.test-message, core.panel.roles-and-permissions]
conditions:
  permissions:
    all: ['channel-notifications:notifications.manage']
---
Las notificaciones a canales publican un mensaje en los grupos y canales de {{site_name}} cada vez que sale algo nuevo en la web. Así nadie tiene que copiar el enlace a mano en Telegram, Discord, Slack o WhatsApp.

## Qué se anuncia y cuándo

| Tipo de contenido | Cuándo sale el mensaje |
|---|---|
| **Eventos**, **Artículos** y **Galerías** | Al guardarlo con **Publicado** (o **Publicada**) activado: al crearlo ya publicado o al activarlo después. |
| **Encuestas** | Si tu web tiene encuestas, cuando se abre por primera vez una encuesta general marcada para anunciarse en los canales. |

- Editar algo que ya estaba publicado no manda otro mensaje.
- Si despublicas un contenido y lo vuelves a publicar, se anuncia otra vez.
- Si despublicas o borras un contenido antes de que salga su mensaje, no se anuncia. Tampoco una encuesta que se cierra ni un tema del foro que se oculta. Lo que ya ha salido no se retira de los canales.
- Cada canal solo recibe los tipos de contenido que marques en él.

El mensaje lleva el título, un extracto de hasta 200 caracteres, el enlace y, en eventos, artículos y galerías, la imagen si la tiene. Las encuestas salen sin imagen.

## Los cuatro canales

| Canal | Qué necesitas |
|---|---|
| **Telegram** | Un bot y el chat, grupo o canal donde escribe |
| **Discord** | La URL de un webhook del canal |
| **Slack** | La URL de un webhook entrante |
| **WhatsApp** | La API de WhatsApp Business o un webhook propio que reenvíe los mensajes |

Puedes activar uno, varios o todos. Cada uno tiene su propia guía para conectarlo.

## Dónde se configura

En el menú lateral, abre **Sistema**, luego **Configuración** y elige **Notificaciones a canales**. La página tiene una pestaña por canal. En cada una:

1. **Canal activo** enciende el canal. El resto de campos aparece al activarlo.
2. En **Credenciales** pegas los datos de conexión. Los tokens y las URL de webhook se guardan cifrados.
3. En **Tipos de contenido** marcas qué se anuncia en ese canal.
4. En **Plantillas de mensajes** puedes cambiar el texto de cada tipo de contenido. Vacías, se usa la plantilla por defecto.
5. **Enviar prueba** manda un mensaje de ejemplo para comprobar la conexión.

Al terminar, pulsa **Guardar**.

## Quién puede configurarlo

Hace falta el permiso **Gestionar notificaciones a canales**. Los administradores lo tienen siempre. Para dárselo a alguien más, añádelo a uno de sus roles en **Roles**. Esa persona también tiene que poder entrar en el panel.

## Datos personales

- **Nombre de quien firma un artículo**: sale en el anuncio si la plantilla lleva `{author}`, como las plantillas por defecto. Es su nombre público, igual que en la web. Si no lo tiene o su cuenta está desactivada, firma la asociación, y una cuenta anonimizada sale con el nombre genérico de los ajustes del sitio. Se lee al enviar, así que cuenta cómo está la cuenta en ese momento.
- **Imágenes**: la imagen de un evento, un artículo o una galería sale con su anuncio. Antes de publicar una en la que se reconozca a alguien, comprueba que puede difundirse también en los canales.
- **Lo ya publicado en un canal no se puede retirar desde la web.** Si alguien pide que se quite su nombre, borra los mensajes a mano en cada canal.
- **Teléfonos de WhatsApp**: los **Destinatarios** no van ligados a ninguna cuenta, así que no salen en las copias de datos ni se borran al dar de baja una cuenta. Apunta solo números de quien haya pedido recibir los anuncios y quítalos cuando te lo pidan.

Quien descarga sus datos ve los artículos que hoy firma y que están o estuvieron publicados. Puede faltar alguno (publicado sin fecha y retirado, borrado o con otra firma ahora), porque la web no guarda registro de los envíos.

## Si algo no sale bien

- **No aparece Notificaciones a canales en el menú**: te falta el permiso, o el módulo no está habilitado.
- **La prueba llega, pero los anuncios no**: comprueba que pulsaste **Guardar** y que el tipo de contenido está marcado en ese canal. Los anuncios reales salen en segundo plano: si tampoco llegan así, avisa a quien mantiene la web para que revise la cola de tareas.
- **Un canal falla y los demás no**: un fallo en un canal no frena a los otros. Revisa sus credenciales y prueba de nuevo con **Enviar prueba**.
- **No sé si un anuncio ha fallado**: los fallos de los anuncios reales no se muestran en el panel. Quedan en el registro de errores de la web.

[[action:filament.admin.configuracion.pages.notification-channel-settings|Abrir las notificaciones a canales]]
