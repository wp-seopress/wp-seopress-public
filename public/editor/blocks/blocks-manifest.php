<?php
/** Generated during packaging from the block.json files. Do not edit. */
defined( 'ABSPATH' ) || exit;
return array (
  'faq' => 
  array (
    '$schema' => 'https://schemas.wp.org/trunk/block.json',
    'apiVersion' => 3,
    'name' => 'wpseopress/faq-block',
    'title' => 'FAQ (legacy)',
    'description' => 'Allows to easily build FAQs',
    'icon' => 'index-card',
    'category' => 'wpseopress',
    'textdomain' => 'wp-seopress',
    'keywords' => 
    array (
      0 => 'faq',
      1 => 'frequently asked questions',
      2 => 'questions',
      3 => 'answers',
      4 => 'help',
      5 => 'support',
    ),
    'supports' => 
    array (
      'html' => false,
      'inserter' => false,
      'color' => 
      array (
        'background' => true,
        'gradients' => true,
        'link' => true,
        'text' => true,
      ),
      'spacing' => 
      array (
        'margin' => true,
        'padding' => true,
      ),
      'typography' => 
      array (
        'fontSize' => true,
        'lineHeight' => true,
        '__experimentalFontFamily' => true,
        '__experimentalFontStyle' => true,
        '__experimentalFontWeight' => true,
        '__experimentalLetterSpacing' => true,
        '__experimentalTextTransform' => true,
        '__experimentalDefaultControls' => 
        array (
          'fontSize' => true,
          'fontFamily' => true,
          'fontStyle' => true,
          'letterSpacing' => true,
          'textTransform' => true,
          'lineHeight' => true,
        ),
      ),
    ),
    'editorScript' => 'file:./index.js',
    'editorStyle' => 'file:./index.css',
    'viewScript' => 'file:./accordion.js',
    'attributes' => 
    array (
      'faqs' => 
      array (
        'type' => 'array',
        'default' => 
        array (
        ),
        'items' => 
        array (
          'type' => 'object',
        ),
      ),
      'listStyle' => 
      array (
        'type' => 'string',
        'default' => 'none',
      ),
      'titleWrapper' => 
      array (
        'type' => 'string',
        'default' => 'h3',
      ),
      'imageSize' => 
      array (
        'type' => 'string',
        'default' => 'thumbnail',
      ),
      'showFAQScheme' => 
      array (
        'type' => 'boolean',
        'default' => false,
      ),
      'showAccordion' => 
      array (
        'type' => 'boolean',
        'default' => false,
      ),
      'isProActive' => 
      array (
        'type' => 'boolean',
        'default' => false,
      ),
      'selectedImageId' => 
      array (
        'type' => 'number',
      ),
    ),
  ),
  'faq-item' => 
  array (
    '$schema' => 'https://schemas.wp.org/trunk/block.json',
    'apiVersion' => 3,
    'name' => 'wpseopress/faq-item',
    'title' => 'FAQ question',
    'description' => 'A question of an FAQ and its answer',
    'icon' => 'editor-help',
    'category' => 'wpseopress',
    'textdomain' => 'wp-seopress',
    'keywords' => 
    array (
      0 => 'faq',
      1 => 'question',
      2 => 'answer',
    ),
    'parent' => 
    array (
      0 => 'wpseopress/faq-block-v2',
    ),
    'usesContext' => 
    array (
      0 => 'wpseopress/faq-heading-level',
    ),
    'attributes' => 
    array (
      'question' => 
      array (
        'type' => 'string',
        'source' => 'html',
        'selector' => '.wpseopress-faq-item__question',
      ),
      'level' => 
      array (
        'type' => 'number',
        'default' => 3,
      ),
      'anchor' => 
      array (
        'type' => 'string',
        'source' => 'attribute',
        'selector' => '.wpseopress-faq-item__question',
        'attribute' => 'id',
      ),
      'openByDefault' => 
      array (
        'type' => 'boolean',
        'default' => false,
      ),
    ),
    'styles' => 
    array (
      0 => 
      array (
        'name' => 'default',
        'label' => 'Default',
        'isDefault' => true,
      ),
      1 => 
      array (
        'name' => 'boxed',
        'label' => 'Boxed',
      ),
      2 => 
      array (
        'name' => 'minimal',
        'label' => 'Minimal',
      ),
    ),
    'supports' => 
    array (
      'html' => false,
      'color' => 
      array (
        'background' => true,
        'link' => true,
        'text' => true,
        'gradients' => true,
      ),
      'spacing' => 
      array (
        'margin' => true,
        'padding' => true,
      ),
      'typography' => 
      array (
        'fontSize' => true,
        'lineHeight' => true,
      ),
    ),
    'editorScript' => 'file:./index.js',
    'style' => 'file:./style-index.css',
  ),
  'faq-v2' => 
  array (
    '$schema' => 'https://schemas.wp.org/trunk/block.json',
    'apiVersion' => 3,
    'name' => 'wpseopress/faq-block-v2',
    'title' => 'FAQ',
    'description' => 'Allows to easily build FAQs',
    'icon' => 'index-card',
    'category' => 'wpseopress',
    'textdomain' => 'wp-seopress',
    'keywords' => 
    array (
      0 => 'faq',
      1 => 'frequently asked questions',
      2 => 'questions',
      3 => 'answers',
      4 => 'help',
      5 => 'support',
    ),
    'allowedBlocks' => 
    array (
      0 => 'wpseopress/faq-item',
    ),
    'attributes' => 
    array (
      'schema' => 
      array (
        'type' => 'object',
        'default' => 
        array (
        ),
      ),
      'printSchema' => 
      array (
        'type' => 'boolean',
        'default' => true,
      ),
      'singleOpen' => 
      array (
        'type' => 'boolean',
        'default' => false,
      ),
      'headingLevel' => 
      array (
        'type' => 'number',
        'default' => 3,
      ),
    ),
    'providesContext' => 
    array (
      'wpseopress/faq-heading-level' => 'headingLevel',
    ),
    'supports' => 
    array (
      'anchor' => true,
      'html' => false,
      'align' => true,
      'background' => 
      array (
        'backgroundImage' => true,
        'backgroundSize' => true,
      ),
      'className' => true,
      'color' => 
      array (
        'background' => true,
        'heading' => false,
        'link' => true,
        'text' => true,
        'gradients' => true,
      ),
      'layout' => true,
      'spacing' => 
      array (
        'margin' => true,
        'padding' => true,
        'blockGap' => true,
      ),
      'typography' => 
      array (
        'fontSize' => true,
        'lineHeight' => true,
        'textAlign' => true,
      ),
    ),
    'editorScript' => 'file:./index.js',
    'editorStyle' => 'file:./index.css',
  ),
  'preferred-source' => 
  array (
    '$schema' => 'https://schemas.wp.org/trunk/block.json',
    'apiVersion' => 3,
    'name' => 'wpseopress/preferred-source',
    'title' => 'Google Preferred Sources',
    'description' => 'Display a button inviting visitors to add your site as a preferred source on Google.',
    'icon' => 'star-filled',
    'category' => 'wpseopress',
    'textdomain' => 'wp-seopress',
    'keywords' => 
    array (
      0 => 'google',
      1 => 'preferred source',
      2 => 'top stories',
      3 => 'follow',
      4 => 'button',
    ),
    'supports' => 
    array (
      'html' => false,
      'align' => 
      array (
        0 => 'left',
        1 => 'center',
        2 => 'right',
      ),
      'color' => 
      array (
        'background' => true,
        'gradients' => true,
        'text' => true,
      ),
      'spacing' => 
      array (
        'margin' => true,
        'padding' => true,
      ),
      'typography' => 
      array (
        'fontSize' => true,
        'lineHeight' => true,
      ),
    ),
    'editorScript' => 'file:./index.js',
    'viewScript' => 'file:./view.js',
    'editorStyle' => 'file:./index.css',
  ),
  'sitemap' => 
  array (
    '$schema' => 'https://schemas.wp.org/trunk/block.json',
    'apiVersion' => 3,
    'name' => 'wpseopress/sitemap',
    'title' => 'Sitemap',
    'description' => 'Display an HTML sitemap',
    'icon' => 'list-view',
    'category' => 'wpseopress',
    'textdomain' => 'wp-seopress',
    'keywords' => 
    array (
      0 => 'sitemap',
      1 => 'navigation',
      2 => 'links',
    ),
    'supports' => 
    array (
      'html' => false,
      'color' => 
      array (
        'background' => true,
        'gradients' => true,
        'link' => true,
        'text' => true,
      ),
      'spacing' => 
      array (
        'margin' => true,
        'padding' => true,
      ),
      'typography' => 
      array (
        'fontSize' => true,
        'lineHeight' => true,
      ),
    ),
    'editorScript' => 'file:./index.js',
    'editorStyle' => 'file:./index.css',
  ),
);
