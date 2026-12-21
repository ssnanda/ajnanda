<?php
/** Page-level primary entity contribution. @package AJNanda */
if (! defined('ABSPATH')) { exit; }

class AJNanda_Search_AI_Schema_Page_Entity_Contributor {
    public static function contribute($context) {
        $role = $context->semantic_intent['effective'];
        if ('service' === $role) {
            $node = array('@type' => 'Service', '@id' => $context->primary_id, 'name' => $context->title, 'url' => $context->url, 'mainEntityOfPage' => array('@id' => $context->webpage_id), 'provider' => array('@id' => $context->identity_id));
            if ($context->description) { $node['description'] = $context->description; }
            if ($context->image) { $node['image'] = $context->image; }
            $offer = self::offer($context);
            if ($offer) { $node['offers'] = $offer; }
            $areas=AJNanda_Search_AI_Service_Area_Registry::effective($context->post_id);
            if ($areas['records']) $node['areaServed']=AJNanda_Search_AI_Service_Area_Registry::schema_values($areas['records']);
            $result=self::result($node,$context);
            $result['nodes']=array_merge($result['nodes'],AJNanda_Search_AI_Service_Area_Registry::schema_nodes($areas['records']));
            return $result;
        }
        if ('product' === $role) {
            $node = array('@type' => 'Product', '@id' => $context->primary_id, 'name' => $context->title, 'url' => $context->url, 'mainEntityOfPage' => array('@id' => $context->webpage_id));
            if ($context->description) { $node['description'] = $context->description; }
            if ($context->image) { $node['image'] = $context->image; }
            $offer = self::offer($context);
            if ($offer) { $node['offers'] = $offer; }
            return self::result($node, $context);
        }
        if ('primary_location' === $role) {
            return array('nodes' => array(), 'relationships' => array(array($context->webpage_id, 'mainEntity', $context->identity_id)));
        }
        return array('nodes' => array(), 'relationships' => array());
    }

    /**
     * Offer for a Service/Product page, supplied by the code that owns pricing
     * (filter `ajnanda_search_ai_service_offer`). The theme never invents a price:
     * no offer from the filter means no offers node.
     */
    private static function offer($context) {
        $offer = apply_filters('ajnanda_search_ai_service_offer', array(), $context);
        if (! is_array($offer) || ! isset($offer['price']) || ! is_numeric($offer['price'])) { return null; }
        $clean = array('@type' => 'Offer', 'price' => (string) $offer['price'], 'priceCurrency' => strtoupper(sanitize_text_field($offer['priceCurrency'] ?? 'USD')), 'url' => $context->url);
        if (! empty($offer['availability'])) { $clean['availability'] = esc_url_raw($offer['availability']); }
        if (! empty($offer['priceSpecification']) && is_array($offer['priceSpecification'])) { $clean['priceSpecification'] = $offer['priceSpecification']; }
        return $clean;
    }

    private static function result($node, $context) {
        return array('nodes' => array($node), 'relationships' => array(array($context->webpage_id, 'mainEntity', $context->primary_id)));
    }
}
