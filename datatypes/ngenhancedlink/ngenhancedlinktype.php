<?php

require_once( __DIR__ . '/../../classes/ngenhancedlinkvalue.php' );

class ngEnhancedLinkType extends eZDataType
{
    const DATA_TYPE_STRING = 'ngenhancedlink';

    const SETTINGS_FIELD = 'data_text5';

    public function __construct()
    {
        parent::__construct( self::DATA_TYPE_STRING,
                             ezpI18n::tr( 'kernel/classes/datatypes', 'Enhanced Link', 'Datatype name' ),
                             array( 'serialize_supported' => true,
                                    'object_serialize_map' => array( 'data_text' => 'text' ) ) );
    }

    public function initializeObjectAttribute( $contentObjectAttribute, $currentVersion, $originalContentObjectAttribute )
    {
        if ( $currentVersion !== false )
        {
            $contentObjectAttribute->setAttribute( 'data_text', $originalContentObjectAttribute->attribute( 'data_text' ) );
            $contentObjectAttribute->setAttribute( 'sort_key_string', $originalContentObjectAttribute->attribute( 'sort_key_string' ) );
            $contentObjectAttribute->setAttribute( 'data_int', $originalContentObjectAttribute->attribute( 'data_int' ) );
        }
    }

    public function validateObjectAttributeHTTPInput( $http, $base, $contentObjectAttribute )
    {
        $variableName = $base . '_data_ngenhancedlink_json_' . $contentObjectAttribute->attribute( 'id' );

        if ( !$http->hasPostVariable( $variableName ) )
            return eZInputValidator::STATE_ACCEPTED;

        $json = trim( $http->postVariable( $variableName ) );
        if ( $json === '' && $contentObjectAttribute->validateIsRequired() )
        {
            $contentObjectAttribute->setValidationError( ezpI18n::tr( 'kernel/classes/datatypes', 'Input required.' ) );
            return eZInputValidator::STATE_INVALID;
        }

        if ( $json !== '' )
        {
            $data = json_decode( $json, true );
            if ( !is_array( $data ) || !isset( $data['type'] ) )
            {
                $contentObjectAttribute->setValidationError( ezpI18n::tr( 'kernel/classes/datatypes', 'Input is not valid JSON.' ) );
                return eZInputValidator::STATE_INVALID;
            }
        }

        return eZInputValidator::STATE_ACCEPTED;
    }

    public function fixupObjectAttributeHTTPInput( $http, $base, $contentObjectAttribute )
    {
    }

    public function fetchObjectAttributeHTTPInput( $http, $base, $contentObjectAttribute )
    {
        $variableName = $base . '_data_ngenhancedlink_json_' . $contentObjectAttribute->attribute( 'id' );

        if ( !$http->hasPostVariable( $variableName ) )
            return false;

        $json = trim( $http->postVariable( $variableName ) );

        if ( $json === '' )
        {
            $contentObjectAttribute->setAttribute( 'data_text', '' );
            $contentObjectAttribute->setAttribute( 'sort_key_string', '' );
            $contentObjectAttribute->setAttribute( 'data_int', 0 );
            return true;
        }

        $data = json_decode( $json, true );
        if ( !is_array( $data ) )
            return false;

        $contentObjectAttribute->setAttribute( 'data_text', $json );
        $this->updateSortKey( $contentObjectAttribute, $data );
        return true;
    }

    public function validateClassAttributeHTTPInput( $http, $base, $classAttribute )
    {
        return eZInputValidator::STATE_ACCEPTED;
    }

    public function fixupClassAttributeHTTPInput( $http, $base, $classAttribute )
    {
    }

    public function fetchClassAttributeHTTPInput( $http, $base, $classAttribute )
    {
        $settingsName = $base . '_data_ngenhancedlink_settings_' . $classAttribute->attribute( 'id' );

        if ( $http->hasPostVariable( $settingsName ) )
        {
            $classAttribute->setAttribute( self::SETTINGS_FIELD, $http->postVariable( $settingsName ) );
            return true;
        }

        return false;
    }

    public function initializeClassAttribute( $classAttribute )
    {
        $settings = $classAttribute->attribute( self::SETTINGS_FIELD );

        if ( $settings === null || $settings === '' )
        {
            $defaults = array(
                'selectionMethod' => 0,
                'selectionRoot' => '',
                'rootDefaultLocation' => false,
                'selectionContentTypes' => array(),
                'allowedLinkType' => 'all',
                'allowedTargetsInternal' => array( 'link', 'link_new_tab', 'embed', 'modal' ),
                'allowedTargetsExternal' => array( 'link', 'link_new_tab' ),
                'enableSuffix' => true,
                'enableLabelInternal' => true,
                'enableLabelExternal' => true,
            );

            $classAttribute->setAttribute( self::SETTINGS_FIELD, json_encode( $defaults ) );
            $classAttribute->store();
        }
    }

    public function serializeContentClassAttribute( $classAttribute, $attributeNode, $attributeParametersNode )
    {
        $settings = (string) $classAttribute->attribute( self::SETTINGS_FIELD );
        if ( $settings === '' )
            return;

        $dom = $attributeParametersNode->ownerDocument;
        $settingsNode = $dom->createElement( 'settings' );
        $settingsNode->appendChild( $dom->createTextNode( $settings ) );
        $attributeParametersNode->appendChild( $settingsNode );
    }

    public function unserializeContentClassAttribute( $classAttribute, $attributeNode, $attributeParametersNode )
    {
        $domNodes = $attributeParametersNode->getElementsByTagName( 'settings' );
        if ( $domNodes->length > 0 )
        {
            $settings = trim( $domNodes->item( 0 )->textContent );
            if ( $settings !== '' )
            {
                $classAttribute->setAttribute( self::SETTINGS_FIELD, $settings );
                $classAttribute->store();
            }
        }
    }

    /**
     * Adds the remote id of the target to an internal link: the id is this
     * installation's own, and names another object, or none, elsewhere.
     */
    public function serializeContentObjectAttribute( $package, $objectAttribute )
    {
        $node = parent::serializeContentObjectAttribute( $package, $objectAttribute );

        $data = $this->decodeValue( $objectAttribute );
        if ( !is_array( $data ) || ( isset( $data['type'] ) && $data['type'] === 'external' ) || empty( $data['id'] ) )
            return $node;

        $target = eZContentObject::fetch( (int) $data['id'] );
        $textNode = $node->getElementsByTagName( 'text' )->item( 0 );
        if ( !$target instanceof eZContentObject || $textNode === null )
            return $node;

        $data['remote_id'] = (string) $target->attribute( 'remote_id' );
        $textNode->textContent = json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

        return $node;
    }

    /**
     * Sets the id of an internal link that names its target by remote id to
     * the id the target has here. Runs after all objects of the package are
     * created, so a link to a later object is resolved too. The remote id
     * stays in the value.
     */
    public function postUnserializeContentObjectAttribute( $package, $objectAttribute )
    {
        $data = $this->decodeValue( $objectAttribute );
        if ( !is_array( $data ) || empty( $data['remote_id'] ) || ( isset( $data['type'] ) && $data['type'] === 'external' ) )
            return false;

        $target = eZContentObject::fetchByRemoteID( (string) $data['remote_id'] );
        if ( !$target instanceof eZContentObject )
        {
            eZDebug::writeWarning( "The target '" . $data['remote_id'] . "' of the enhanced link in attribute " .
                                   $objectAttribute->attribute( 'id' ) . ' does not exist', __METHOD__ );
            return false;
        }

        $data['id'] = (int) $target->attribute( 'id' );
        $objectAttribute->setAttribute( 'data_text', json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
        $this->updateSortKey( $objectAttribute, $data );

        return true;
    }

    public function storeObjectAttribute( $contentObjectAttribute )
    {
        $data = $this->decodeValue( $contentObjectAttribute );
        if ( is_array( $data ) )
        {
            $data = $this->registerExternalURL( $contentObjectAttribute, $data );
            $this->updateSortKey( $contentObjectAttribute, $data );
        }
    }

    /**
     * Links the stored version to the URL it uses, as the URL datatype does. Without its row in ezurl_object_link the
     * URL counts as unused, and is removed as soon as the last other field that uses it no longer does.
     */
    public function postStore( $contentObjectAttribute )
    {
        $attributeID = (int) $contentObjectAttribute->attribute( 'id' );
        $version = (int) $contentObjectAttribute->attribute( 'version' );
        if ( $attributeID <= 0 )
            return;

        $urlID = $this->externalURLID( $this->decodeValue( $contentObjectAttribute ) );
        // A URL that does not exist gets no row
        $wanted = $urlID > 0 && eZURL::fetch( $urlID ) instanceof eZURL ? array( $urlID ) : array();
        $linked = array_map( 'intval', (array) eZURLObjectLink::fetchLinkList( $attributeID, $version, false ) );
        if ( $linked === $wanted )
            return;

        $db = eZDB::instance();
        $db->begin();
        try
        {
            eZURLObjectLink::removeURLlinkList( $attributeID, $version );
            foreach ( $wanted as $id )
                eZURLObjectLink::create( $id, $attributeID, $version )->store();
        }
        catch ( Throwable $e )
        {
            if ( $db->transactionCounter() > 0 )
                $db->rollback();
            throw $e;
        }
        $db->commit();
    }

    /**
     * Removes the links of a version, or of all versions, to their URLs. The URLs stay: enhanced links stored before
     * their URLs were registered can still use them.
     */
    public function deleteStoredObjectAttribute( $contentObjectAttribute, $version = null )
    {
        eZURLObjectLink::removeURLlinkList( $contentObjectAttribute->attribute( 'id' ), $version ? $version : false );
    }

    public function objectAttributeContent( $contentObjectAttribute )
    {
        $data = $this->decodeValue( $contentObjectAttribute );
        if ( !is_array( $data ) )
            return new ngEnhancedLinkValue();

        $type = isset( $data['type'] ) ? $data['type'] : 'internal';
        $label = isset( $data['label'] ) ? $data['label'] : null;
        $target = isset( $data['target'] ) ? $data['target'] : ngEnhancedLinkValue::TARGET_LINK;
        $suffix = isset( $data['suffix'] ) ? $data['suffix'] : null;
        $relAttribute = isset( $data['rel_attribute'] ) ? $data['rel_attribute'] : null;

        if ( $type === 'external' )
        {
            $reference = $this->resolveExternalReference( $contentObjectAttribute, $data );
            return new ngEnhancedLinkValue( $reference, $label, $target, null, $relAttribute, $type );
        }

        $reference = isset( $data['id'] ) ? (int) $data['id'] : 0;
        return new ngEnhancedLinkValue( $reference, $label, $target, $suffix, $relAttribute, $type );
    }

    public function hasObjectAttributeContent( $contentObjectAttribute )
    {
        $data = $this->decodeValue( $contentObjectAttribute );
        return is_array( $data ) && isset( $data['type'] );
    }

    public function isIndexable()
    {
        return true;
    }

    public function isInformationCollector()
    {
        return false;
    }

    public function sortKeyType()
    {
        return 'string';
    }

    public function sortKey( $contentObjectAttribute )
    {
        $sortKey = $contentObjectAttribute->attribute( 'sort_key_string' );
        if ( $sortKey !== null && $sortKey !== '' )
            return $sortKey;

        $value = $this->objectAttributeContent( $contentObjectAttribute );
        return (string) $value;
    }

    public function title( $contentObjectAttribute, $name = null )
    {
        $value = $this->objectAttributeContent( $contentObjectAttribute );
        return $value->label !== null && $value->label !== '' ? (string) $value->label : (string) $value;
    }

    public function metaData( $contentObjectAttribute )
    {
        $value = $this->objectAttributeContent( $contentObjectAttribute );
        $parts = array();

        if ( $value->label !== null && $value->label !== '' )
            $parts[] = (string) $value->label;

        $ref = (string) $value;
        if ( $ref !== '' )
            $parts[] = $ref;

        return implode( ' ', $parts );
    }

    public function toString( $contentObjectAttribute )
    {
        return (string) $contentObjectAttribute->attribute( 'data_text' );
    }

    public function fromString( $contentObjectAttribute, $string )
    {
        $contentObjectAttribute->setAttribute( 'data_text', $string );

        $data = json_decode( $string, true );
        if ( is_array( $data ) )
            $this->updateSortKey( $contentObjectAttribute, $data );
        else
            $contentObjectAttribute->setAttribute( 'sort_key_string', '' );
    }

    protected function decodeValue( $contentObjectAttribute )
    {
        $text = trim( (string) $contentObjectAttribute->attribute( 'data_text' ) );
        if ( $text === '' )
            return null;

        $data = json_decode( $text, true );
        return is_array( $data ) ? $data : null;
    }

    /**
     * Gives a link that states its URL as text the id of that URL in ezurl.
     */
    protected function registerExternalURL( $contentObjectAttribute, $data )
    {
        if ( !isset( $data['type'], $data['url'] ) || $data['type'] !== 'external' || !is_string( $data['url'] ) || trim( $data['url'] ) === '' )
            return $data;

        $urlID = (int) eZURL::registerURL( $data['url'] );
        if ( $urlID > 0 && ( !isset( $data['id'] ) || $data['id'] !== $urlID ) )
        {
            $data['id'] = $urlID;
            $contentObjectAttribute->setAttribute( 'data_text', json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
        }

        return $data;
    }

    protected function externalURLID( $data )
    {
        return is_array( $data ) && isset( $data['type'], $data['id'] ) && $data['type'] === 'external' ? (int) $data['id'] : 0;
    }

    protected function updateSortKey( $contentObjectAttribute, $data )
    {
        $type = isset( $data['type'] ) ? $data['type'] : 'internal';

        if ( $type === 'external' )
        {
            $url = $this->resolveExternalReference( $contentObjectAttribute, $data );
            $contentObjectAttribute->setAttribute( 'sort_key_string', (string) $url );
            $contentObjectAttribute->setAttribute( 'data_int', 0 );
        }
        else
        {
            $id = isset( $data['id'] ) ? (int) $data['id'] : 0;
            $contentObjectAttribute->setAttribute( 'sort_key_string', (string) $id );
            $contentObjectAttribute->setAttribute( 'data_int', $id );
        }
    }

    protected function resolveExternalReference( $contentObjectAttribute, $data )
    {
        if ( isset( $data['url'] ) && $data['url'] !== '' && $data['url'] !== null )
            return (string) $data['url'];

        $sortKey = $contentObjectAttribute->attribute( 'sort_key_string' );
        if ( $sortKey !== null && $sortKey !== '' )
            return (string) $sortKey;

        $urlId = isset( $data['id'] ) ? (int) $data['id'] : 0;
        if ( $urlId > 0 && class_exists( 'eZURL' ) )
        {
            $url = eZURL::fetch( $urlId );
            if ( $url instanceof eZURL )
                return $url->attribute( 'url' );
        }

        return '';
    }
}

eZDataType::register( ngEnhancedLinkType::DATA_TYPE_STRING, 'ngEnhancedLinkType' );
