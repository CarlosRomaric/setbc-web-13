<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * ============================================================================
 *  LE NETTOYAGE DU HTML DES RÉPONSES DU GUIDE
 * ============================================================================
 *
 * La réponse d'une question est saisie dans un éditeur de texte enrichi (Trix) :
 * elle contient donc du HTML, et le volet d'aide l'affiche SANS l'échapper.
 * C'est la seule façon d'obtenir du gras, des listes et des liens à l'écran.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CE FICHIER EXISTE
 * ----------------------------------------------------------------------------
 *
 * Afficher du HTML non échappé, c'est ouvrir la porte à une attaque qu'on appelle
 * « XSS stockée ». Le principe est simple et redoutable : si quelqu'un parvient à
 * enregistrer du JavaScript dans une réponse, ce code s'exécute ensuite dans le
 * navigateur de CHAQUE utilisateur qui ouvre le guide — avec sa session, ses
 * droits. Une seule ligne enregistrée une fois suffit.
 *
 * On ne fait donc jamais confiance à ce qui arrive du navigateur, même quand la
 * saisie est réservée à un profil de confiance. Un compte peut être compromis, et
 * la règle « qui a le droit d'écrire » peut changer un jour sans que personne ne
 * repense à cette page.
 *
 * ----------------------------------------------------------------------------
 *  LE PRINCIPE : UNE LISTE BLANCHE, PAS UNE LISTE NOIRE
 * ----------------------------------------------------------------------------
 *
 * On n'essaie PAS d'énumérer ce qui est dangereux — cette liste-là est infinie et
 * on en oublie toujours. On énumère ce qui est AUTORISÉ, et tout le reste tombe.
 * Une balise inconnue disparaît ; un attribut non listé disparaît ; un lien dont
 * l'adresse n'est pas explicitement permise disparaît.
 *
 * Le texte, lui, n'est jamais perdu : retirer une balise ne supprime pas ce
 * qu'elle contient. Un `<script>alerte</script>` laisse le mot « alerte », pas de
 * code exécutable.
 *
 * On s'appuie sur l'extension DOM de PHP (fournie d'office) : elle CONSTRUIT
 * l'arbre du document, ce qui rend le nettoyage fiable. Une approche par
 * expressions régulières se ferait contourner par une balise mal fermée ou une
 * casse inattendue.
 */
class GuideHtml
{
    /**
     * Les balises qu'un rédacteur peut employer.
     *
     * Elles correspondent à ce que la barre d'outils de Trix sait produire :
     * gras, italique, souligné, barré, titre, citation, listes, liens, code.
     * Les images et les tableaux sont volontairement absents.
     */
    private const ALLOWED_TAGS = [
        'p', 'br', 'div',
        'strong', 'b', 'em', 'i', 'u', 'del', 'strike', 's',
        'h1', 'h2', 'h3', 'h4',
        'ul', 'ol', 'li',
        'blockquote', 'pre', 'code',
        'a',
    ];

    /**
     * Les attributs autorisés, balise par balise.
     *
     * Tout le reste tombe. C'est ce qui neutralise les attributs « événements »
     * (onclick, onerror, onmouseover…), lesquels exécutent du JavaScript sans
     * qu'aucune balise <script> n'apparaisse jamais dans le contenu.
     */
    private const ALLOWED_ATTRIBUTES = [
        'a' => ['href'],
    ];

    /**
     * Les schémas d'adresse acceptés dans un lien.
     *
     * ⚠️ Sans ce contrôle, « javascript:… » dans un href exécute du code au clic.
     * On accepte aussi les adresses relatives (/rechargements) et les ancres (#),
     * qui n'ont pas de schéma du tout.
     */
    private const ALLOWED_LINK_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /**
     * Nettoie le HTML d'une réponse et le rend prêt à être affiché.
     *
     * @param  string|null  $html  Ce que le navigateur a envoyé.
     * @return string              Du HTML sûr, ou une chaîne vide.
     */
    public static function clean(?string $html): string
    {
        $html = trim((string) $html);

        if ($html === '') {
            return '';
        }

        $document = new DOMDocument();

        // Les avertissements de l'analyseur sont mis de côté : un contenu venu
        // d'un navigateur n'est pas toujours du HTML impeccable, et ce n'est pas
        // grave — l'arbre est construit quand même, et c'est lui qui compte.
        $previous = libxml_use_internal_errors(true);

        // Deux précautions à l'analyse :
        //   - l'en-tête XML force l'UTF-8, sans quoi les accents ressortent abîmés ;
        //   - LIBXML_HTML_NOIMPLIED/NODEFDTD évitent que PHP ajoute lui-même des
        //     <html><body> autour du fragment, qu'il faudrait ensuite retirer.
        $document->loadHTML(
            '<?xml encoding="UTF-8"><div id="guide-root">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById('guide-root');

        if (! $root) {
            return '';
        }

        self::cleanChildren($root);

        // On réécrit le contenu du conteneur technique, pas le conteneur lui-même.
        $cleaned = '';
        foreach ($root->childNodes as $child) {
            $cleaned .= $document->saveHTML($child);
        }

        return trim($cleaned);
    }

    /**
     * Vrai si, une fois les balises retirées, il ne reste rien de lisible.
     *
     * Sert à la validation : une réponse composée uniquement de balises interdites
     * (ou d'un paragraphe vide produit par l'éditeur) doit être refusée comme si
     * le champ était vide. Sans ça, on enregistrerait « <p><br></p> », qui passe
     * pour rempli mais n'affiche rien.
     */
    public static function isBlank(?string $html): bool
    {
        $text = html_entity_decode(
            strip_tags((string) $html),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );

        // L'espace insécable (&nbsp;) n'est pas vu comme un blanc par trim() :
        // les éditeurs en sèment, et une réponse qui n'en contient que ça est vide.
        $text = str_replace("\xC2\xA0", ' ', $text);

        return trim($text) === '';
    }

    /**
     * Convertit une réponse écrite en TEXTE BRUT vers du HTML équivalent.
     *
     * Les réponses saisies avant l'éditeur enrichi sont du texte avec de vrais
     * retours à la ligne, jusqu'ici rendus par la CSS (white-space: pre-line).
     * Affichées telles quelles en HTML, elles s'écraseraient sur une seule ligne.
     *
     * Une ligne vide sépare deux paragraphes ; un simple retour devient un <br>.
     * Le texte est échappé au passage : s'il contenait des chevrons, ils
     * s'affichent, ils ne deviennent pas des balises.
     */
    public static function fromPlainText(?string $text): string
    {
        $text = trim((string) $text);

        if ($text === '') {
            return '';
        }

        // On normalise les fins de ligne Windows/Mac avant de découper.
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        $paragraphs = preg_split('/\n{2,}/', $text);
        $html = '';

        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);

            if ($paragraph === '') {
                continue;
            }

            $escaped = htmlspecialchars($paragraph, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $html .= '<p>' . str_replace("\n", '<br>', $escaped) . '</p>';
        }

        return $html;
    }

    /**
     * Vrai si le contenu ne comporte aucune balise : c'est donc de l'ancien texte
     * brut, qui n'est jamais passé par l'éditeur enrichi.
     */
    public static function looksLikePlainText(?string $content): bool
    {
        $content = (string) $content;

        return $content !== '' && strip_tags($content) === $content;
    }

    /**
     * Parcourt les enfants d'un nœud et applique la liste blanche.
     *
     * On copie la liste des enfants AVANT de la parcourir : retirer un nœud
     * pendant l'itération décale la collection (elle est « vivante ») et on
     * sauterait un élément sur deux.
     */
    private static function cleanChildren(DOMNode $node): void
    {
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            self::cleanNode($child);
        }
    }

    private static function cleanNode(DOMNode $node): void
    {
        // Le texte est toujours conservé tel quel : il sera échappé à l'écriture.
        if ($node->nodeType === XML_TEXT_NODE) {
            return;
        }

        // Commentaires HTML, instructions de traitement, doctype… : rien à faire
        // ici de tout ça, on les supprime sans état d'âme.
        if (! $node instanceof DOMElement) {
            $node->parentNode->removeChild($node);

            return;
        }

        $tag = strtolower($node->nodeName);

        // On descend AVANT de décider du sort de la balise : ainsi, si on doit la
        // « déballer », son contenu a déjà été nettoyé.
        self::cleanChildren($node);

        if (! in_array($tag, self::ALLOWED_TAGS, true)) {
            self::unwrap($node, $tag);

            return;
        }

        self::cleanAttributes($node, $tag);
    }

    /**
     * Retire une balise non autorisée en GARDANT son contenu — sauf pour les
     * balises dont le contenu est du code, où l'on jette tout.
     *
     * Déballer <span> et garder le texte est le bon comportement : on perd la mise
     * en forme, pas l'information. Mais déballer <script> laisserait le code
     * source s'afficher en toutes lettres dans le guide, et déballer <style>
     * afficherait des règles CSS. Ces deux-là partent avec leur contenu.
     */
    private static function unwrap(DOMElement $node, string $tag): void
    {
        if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed'], true)) {
            $node->parentNode->removeChild($node);

            return;
        }

        while ($node->firstChild) {
            $node->parentNode->insertBefore($node->firstChild, $node);
        }

        $node->parentNode->removeChild($node);
    }

    private static function cleanAttributes(DOMElement $node, string $tag): void
    {
        $allowed = self::ALLOWED_ATTRIBUTES[$tag] ?? [];

        // Même précaution que pour les enfants : la collection d'attributs est
        // vivante, on la copie avant d'y retirer quoi que ce soit.
        $names = [];
        foreach ($node->attributes as $attribute) {
            $names[] = $attribute->nodeName;
        }

        foreach ($names as $name) {
            if (! in_array(strtolower($name), $allowed, true)) {
                $node->removeAttribute($name);
            }
        }

        if ($tag === 'a') {
            self::cleanLink($node);
        }
    }

    /**
     * Vérifie l'adresse d'un lien, et le neutralise si elle n'est pas permise.
     *
     * Un lien dont l'adresse est refusée perd son href : il reste affiché comme du
     * texte, l'information n'est pas perdue, mais il n'est plus cliquable.
     *
     * On ajoute rel="noopener noreferrer" sur les liens externes : sans ça, la
     * page ouverte peut manipuler celle d'origine via window.opener.
     */
    private static function cleanLink(DOMElement $node): void
    {
        $href = trim($node->getAttribute('href'));

        if ($href === '') {
            $node->removeAttribute('href');

            return;
        }

        // Adresse relative ou ancre : pas de schéma, donc rien à contrôler.
        if (str_starts_with($href, '/') || str_starts_with($href, '#')) {
            $node->setAttribute('href', $href);

            return;
        }

        $scheme = strtolower((string) parse_url($href, PHP_URL_SCHEME));

        if (! in_array($scheme, self::ALLOWED_LINK_SCHEMES, true)) {
            $node->removeAttribute('href');

            return;
        }

        $node->setAttribute('href', $href);
        $node->setAttribute('target', '_blank');
        $node->setAttribute('rel', 'noopener noreferrer');
    }
}
