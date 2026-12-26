<?php

declare(strict_types=1);

namespace Modules\ChannelNotifications\Infrastructure\Legal;

use App\Application\Legal\Contracts\AbstractPrivacyPolicyPieces;
use App\Application\Legal\DTOs\PolicyCategoryDTO;
use App\Application\Legal\DTOs\PolicyLineDTO;
use App\Application\Legal\DTOs\PolicyUseDTO;
use App\Domain\PersonalData\PersonalDataLegalBasis;

/**
 * What the privacy policy says about the announcements on other platforms (channel-notifications#67). In Spanish and written here, as the policy is
 * only put together in Spanish. It has no dependencies: the core also asks for it while the module is off.
 *
 * The site keeps no record of what it sent. The telephones and the chat are in the settings, tied to no account:
 * leaving the site does not take them away, and the text says so.
 */
final class ChannelNotificationsPolicyPieces extends AbstractPrivacyPolicyPieces
{
    public function uses(): array
    {
        return [
            new PolicyUseDTO(
                key: 'channel-notifications.announcements',
                title: 'Anuncios en otras plataformas',
                data: 'Si la asociación lo ha activado, puede enviar un anuncio a Telegram, Discord, Slack o WhatsApp cuando {{anunciado}}. El anuncio lleva el título, un extracto, el enlace y, a veces, la imagen. El extracto de lo que escribe una persona no lleva el nombre de quien lo escribe. Solo los artículos llevan el nombre público del autor, si lo tiene. Si avisa por WhatsApp a personas concretas, guarda también sus teléfonos, y WhatsApp los recibe para enviarles el aviso. Si avisa por Telegram, guarda el identificador del chat donde se publican, que puede ser el de una persona.',
                legalBasis: 'Interés legítimo en difundir lo que publica la asociación (art. 6.1.f RGPD) para el nombre del autor y los extractos, y consentimiento (art. 6.1.a) para quien da su teléfono o su chat. Para las imágenes, lo indicado en "Fotografías".',
                legalBases: [PersonalDataLegalBasis::LegitimateInterests, PersonalDataLegalBasis::Consent],
                mandatory: 'No.',
                retention: 'La web no guarda registro de los envíos. Lo enviado a una plataforma no se puede retirar desde la web, hay que borrarlo en esa plataforma. Los teléfonos de WhatsApp y el chat de Telegram se guardan hasta que la persona pide que se quiten. No están unidos a ninguna cuenta, así que no salen al descargar sus datos ni se quitan al darse de baja de la web: escriba a la asociación.',
            ),
        ];
    }

    public function categories(): array
    {
        return [
            new PolicyCategoryDTO('Destinatarios de los anuncios', 'Teléfono de quien quiere recibirlos por WhatsApp e identificador del chat de Telegram donde se publican.'),
        ];
    }

    public function recipients(): array
    {
        return [
            new PolicyLineDTO('Las plataformas de anuncios (Telegram, Discord, Slack o WhatsApp), si la asociación las usa, que reciben lo que se anuncia y, en los artículos, el nombre público del autor. WhatsApp recibe además el teléfono de las personas a las que se avisa.', order: 1),
            new PolicyLineDTO('El servicio que reenvía los anuncios a grupos de WhatsApp, si la asociación usa uno, que recibe lo mismo que se anuncia, sin ningún teléfono.', order: 2),
        ];
    }

    public function transfers(): array
    {
        return [
            new PolicyLineDTO('Telegram, Discord y Slack, si la asociación los usa para sus anuncios, también pueden tratar lo que se anuncia, incluido el nombre público del autor de un artículo, fuera del Espacio Económico Europeo. No los contrata la asociación y se rigen por sus propias políticas de privacidad.', order: 1),
            new PolicyLineDTO('WhatsApp, si la asociación lo usa para sus anuncios con una cuenta de empresa de Meta, también puede tratar fuera del Espacio Económico Europeo lo que se anuncia y los teléfonos de las personas a las que se avisa, según las condiciones de esa cuenta y su política de privacidad.', order: 2),
            new PolicyLineDTO('El servicio que reenvía los anuncios a grupos de WhatsApp, si la asociación usa uno, puede estar dentro o fuera del Espacio Económico Europeo, según el que haya elegido.', order: 3),
        ];
    }
}
