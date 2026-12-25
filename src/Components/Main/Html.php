<?php

namespace Typefoundry\Letterpress\Components\Main;

use Typefoundry\Letterpress\Component\AsEmailComponent;
use Typefoundry\Letterpress\Component\ComponentAttributes;
use Typefoundry\Letterpress\Rendering\RenderContext;
use Typefoundry\Letterpress\Rendering\RendersHtml;

/**
 * <Html lang="en" theme="promo" syntax="simple" :utm="{utm_campaign: 'restock'}">: the document. Without <Head> in
 * it, it adds the <head> itself, with the subject of the e-mail as the title: <Head> is written for <Style>, <Meta>
 * and <Font>.
 *
 * What is of the whole e-mail is on it: its theme, the template engine it is sent with, the UTM parameters of its
 * links. The e-mail is built in them; the arguments of render() override the theme and the template engine.
 *
 * A built-in component: the public properties are its props. The template is of the template engine.
 * A component of the application with the same name replaces it.
 */
#[AsEmailComponent(name: 'Html')]
final class Html implements RendersHtml
{
    public string $lang = 'en';

    public string $dir = 'ltr';

    /** The name of the theme of the e-mail (letterpress.themes): its components, its CSS, Tailwind; '': the default one */
    public string $theme = '';

    /**
     * The template engine the e-mail is sent with, "template_engine" of the mail service (TemplateSyntax): simple,
     * velocity, liquid, handlebars, mustache, mailchimp; '': none, plain HTML. In the template it is
     * "email_syntax", <Substitution> writes the substitutions in it.
     */
    public string $syntax = '';

    /** @var array<string, string> the UTM parameters of its links, over letterpress.utm.parameters; an empty value removes one */
    public array $utm = [];

    /** The <title> of the <head> it adds when there is no <Head>; by default the subject of the e-mail */
    public string $title = '';

    public function render(RenderContext $context): string
    {
        $e = $context->e(...);
        $a = $context->attributes();

        return '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">'
            // xmlns: the VML of Outlook (Background)
            .'<html lang="'.$e($this->lang).'" dir="'.$e($this->dir).'" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office" '.$a.'>'."\n"
            .$this->withHead($context)
            .'</html>';
    }

    /**
     * The content, with a <head> before it when there is no <Head>: <Head> is written only for <Style>, <Meta>, <Font>.
     */
    private function withHead(RenderContext $context): string
    {
        // Some mail clients drop the <html> and keep the body: the language and the direction go inside it too
        $content = $context->children([RenderContext::LANGUAGE => ['lang' => $this->lang, 'dir' => $this->dir]]);
        if (1 === preg_match('~<head[\s>]~i', $content)) {
            return $content;
        }
        $head = new Head();
        $head->title = $this->title;

        return $head->render($context->with(static fn (): string => '', new ComponentAttributes()))."\n".$content;
    }
}
