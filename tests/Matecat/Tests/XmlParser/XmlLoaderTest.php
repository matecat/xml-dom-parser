<?php
/**
 * Created by PhpStorm.
 * @author hashashiyyin domenico@translated.net / ostico@gmail.com
 * Date: 22/04/24
 * Time: 18:55
 *
 */

declare(strict_types=1);

namespace Matecat\Tests\XmlParser;

use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMNode;
use Exception;
use Matecat\XmlParser\Config;
use Matecat\XmlParser\Exception\InvalidXmlException;
use Matecat\XmlParser\Exception\XmlParsingException;
use Matecat\XmlParser\XmlDomLoader;
use PHPUnit\Framework\Attributes\Test;

class XmlLoaderTest extends Base
{
    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function keepsNonAsciiAttributesWithoutXmlDeclaration(): void
    {
        $dom = XmlDomLoader::load('<ph id="1" disp="Condomínio"/>');

        $this->assertSame('UTF-8', $dom->encoding);
        $this->assertSame('<ph id="1" disp="Condomínio"/>', $dom->saveXML($dom->documentElement));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function keepsNonAsciiAttributesWithARootElementSet(): void
    {
        $dom = XmlDomLoader::load('Hi <ph id="1" disp="Condomínio"/>', new Config('root'));

        $this->assertSame('<ph id="1" disp="Condomínio"/>', $dom->saveXML($dom->getElementsByTagName('ph')->item(0)));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function keepsTheDeclaredEncoding(): void
    {
        // "\xED" is "í" in ISO-8859-1
        $xml = "<?xml version=\"1.0\" encoding=\"ISO-8859-1\"?>\n<ph disp=\"Condom\xEDnio\"/>\n";
        $dom = XmlDomLoader::load($xml);

        $this->assertSame('ISO-8859-1', $dom->encoding);
        $this->assertSame($xml, $dom->saveXML());
        $this->assertSame('<ph disp="Condomínio"/>', $dom->saveXML($dom->documentElement));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function canCallLibxmlAndDom(): void
    {
        $domObject = XmlDomLoader::load($this->getTestFile('xliff12-with-more-emojis.xliff'));
        $tUnitsNodeList = $domObject->getElementsByTagName('trans-unit');

        $this->assertEquals(3, $tUnitsNodeList->length);

        /** @var DOMElement $tUnit */
        foreach ($tUnitsNodeList as $tUnit) {
            /** @var DOMAttr $elem */
            $elem = $tUnit->attributes->getNamedItem('id');
            if ($elem->value == "328_2") {
                $this->assertEquals(
                    'Look at these fantastic emojis: 👨🗔🇺🇸9️⃣👋🏻',
                    $tUnit->getElementsByTagName("source")->item(0)->nodeValue
                );
            }
        }
    }

    /**
     * @throws InvalidXmlException
     */
    #[Test]
    public function throwsExceptionOnInvalidXml(): void
    {
        $this->expectException(XmlParsingException::class);
        XmlDomLoader::load('<invalid><xml>');
    }

    /**
     * @throws InvalidXmlException
     */
    #[Test]
    public function throwsExceptionOnDocumentTypeWhenNotAllowed(): void
    {
        $xmlWithDoctype = '<!DOCTYPE html><html lang="it"><body>Test</body></html>';

        $this->expectException(XmlParsingException::class);
        $this->expectExceptionMessage('Document types are not allowed.');

        XmlDomLoader::load($xmlWithDoctype, new Config(null, false));
    }

    /**
     */
    #[Test]
    public function allowsDocumentTypeWhenConfigured(): void
    {
        $xmlWithDoctype = '<!DOCTYPE html><html lang="it"><body>Test</body></html>';
        try {
            XmlDomLoader::load($xmlWithDoctype, new Config(null, true));
        } catch (Exception) {
            $this->fail('Validation failed');
        }
    }

    /**
     */
    #[Test]
    public function validatesWithCallable(): void
    {
        $xml = '<root><item>Test</item></root>';

        $validator = function (DOMDocument $dom): bool {
            return $dom->getElementsByTagName('item')->length === 1;
        };

        try {
            $config = new Config(null, false, 0, $validator);
            XmlDomLoader::load($xml, $config);
        } catch (Exception) {
            $this->fail('Validation failed');
        }
    }

    /**
     * @throws XmlParsingException
     */
    #[Test]
    public function throwsExceptionWhenCallableReturnsFalse(): void
    {
        $xml = '<root><item>Test</item></root>';

        $validator = function (): bool {
            return false;
        };

        $config = new Config(null, false, 0, $validator);

        $this->expectException(InvalidXmlException::class);
        $this->expectExceptionMessage('The XML is not valid.');

        XmlDomLoader::load($xml, $config);
    }

    /**
     * @throws XmlParsingException
     */
    #[Test]
    public function throwsExceptionWhenCallableThrowsException(): void
    {
        $xml = '<root><item>Test</item></root>';

        $validator = function (): bool {
            throw new Exception('Validation failed');
        };

        $config = new Config(null, false, 0, $validator);

        $this->expectException(InvalidXmlException::class);

        XmlDomLoader::load($xml, $config);
    }

    /**
     * @throws InvalidXmlException
     */
    #[Test]
    public function throwsExceptionForInvalidSchemaPath(): void
    {
        $xml = '<root><item>Test</item></root>';

        $config = new Config(null, false, 0, '/non/existent/schema.xsd');

        $this->expectException(XmlParsingException::class);
        $this->expectExceptionMessage('The schemaOrCallable argument has to be a valid path to XSD file or callable.');

        XmlDomLoader::load($xml, $config);
    }

    /**
     */
    #[Test]
    public function validatesWithSchemaFile(): void
    {
        // Create a temporary XSD schema file
        $xsdContent = '<?xml version="1.0" encoding="UTF-8"?>
<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">
    <xs:element name="root">
        <xs:complexType>
            <xs:sequence>
                <xs:element name="item" type="xs:string"/>
            </xs:sequence>
        </xs:complexType>
    </xs:element>
</xs:schema>';

        $xsdFile = sys_get_temp_dir() . '/test_schema_' . uniqid() . '.xsd';
        file_put_contents($xsdFile, $xsdContent);

        try {
            $xml = '<root><item>Test</item></root>';
            $config = new Config(null, false, 0, $xsdFile);
            XmlDomLoader::load($xml, $config);
        } catch (Exception) {
            $this->fail('Validation failed');
        } finally {
            unlink($xsdFile);
        }
    }

    /**
     * @throws InvalidXmlException
     */
    #[Test]
    public function throwsExceptionWhenSchemaValidationFails(): void
    {
        // Create a temporary XSD schema file that won't match
        $xsdContent = '<?xml version="1.0" encoding="UTF-8"?>
<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema">
    <xs:element name="different">
        <xs:complexType>
            <xs:sequence>
                <xs:element name="other" type="xs:string"/>
            </xs:sequence>
        </xs:complexType>
    </xs:element>
</xs:schema>';

        $xsdFile = sys_get_temp_dir() . '/test_schema_fail_' . uniqid() . '.xsd';
        file_put_contents($xsdFile, $xsdContent);

        try {
            $xml = '<root><item>Test</item></root>';
            $config = new Config(null, false, 0, $xsdFile);

            $this->expectException(XmlParsingException::class);

            XmlDomLoader::load($xml, $config);
        } finally {
            unlink($xsdFile);
        }
    }

    /**
     */
    #[Test]
    public function loadsWithRootElementConfig(): void
    {
        try {
            $xmlFragment = '<item>Test</item><item>Test2</item>';
            $config = new Config('root', false);
            $dom = XmlDomLoader::load($xmlFragment, $config);
        } catch (Exception) {
            $this->fail('Validation failed');
        }
        
        $this->assertEquals(2, $dom->getElementsByTagName('item')->length);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function doesNotLoadExternalEntitiesByDefault(): void
    {
        $file = $this->createTempFile("EXTERNAL-ENTITY-CANARY");

        $dom = XmlDomLoader::load(
            "<!DOCTYPE r [<!ENTITY x SYSTEM \"file://$file\">]><r><a>&x;</a></r>",
            new Config(null, true, LIBXML_NONET)
        );

        $this->assertStringNotContainsString("EXTERNAL-ENTITY-CANARY", $this->collectNodeValues($dom));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function doesNotLoadAnExternalDtdByDefault(): void
    {
        $dtd = $this->createTempFile("<!ENTITY x \"EXTERNAL-DTD-CANARY\">");

        $dom = XmlDomLoader::load(
            "<!DOCTYPE r SYSTEM \"file://$dtd\"><r><a>&x;</a></r>",
            new Config(null, true, LIBXML_NONET)
        );

        $this->assertStringNotContainsString("EXTERNAL-DTD-CANARY", $this->collectNodeValues($dom));
    }

    /**
     * DTD validation on parse is an explicit opt-in through the libxml options.
     *
     * @throws Exception
     */
    #[Test]
    public function loadsExternalEntitiesOnlyWhenDtdValidationIsRequested(): void
    {
        $file = $this->createTempFile("EXTERNAL-ENTITY-CANARY");

        $dom = XmlDomLoader::load(
            "<!DOCTYPE r [<!ENTITY x SYSTEM \"file://$file\">]><r><a>&x;</a></r>",
            new Config(null, true, LIBXML_NONET | LIBXML_DTDVALID)
        );

        $this->assertStringContainsString("EXTERNAL-ENTITY-CANARY", $this->collectNodeValues($dom));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function validatesAgainstTheConfigDtd(): void
    {
        $dtd = $this->createTempFile("<!ELEMENT r (a)>\n<!ELEMENT a EMPTY>\n");

        $dom = XmlDomLoader::load('<r><a/></r>', new Config(dtd: $dtd));

        $this->assertSame('r', $dom->documentElement?->nodeName);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function rejectsADocumentThatDoesNotFollowTheConfigDtd(): void
    {
        $dtd = $this->createTempFile("<!ELEMENT r (a)>\n<!ELEMENT a EMPTY>\n");

        $this->expectException(XmlParsingException::class);
        $this->expectExceptionMessage('Element r content does not follow the DTD');

        XmlDomLoader::load('<r><b/></r>', new Config(dtd: $dtd));
    }

    /**
     * The README example for a DTD held in memory.
     *
     * @throws Exception
     */
    #[Test]
    public function validatesAgainstADtdHeldInMemory(): void
    {
        $dtdContent = '<!ELEMENT note (to, body)> <!ELEMENT to (#PCDATA)> <!ELEMENT body (#PCDATA)>';
        $config = new Config(dtd: 'data://text/plain;base64,' . base64_encode($dtdContent));

        $dom = XmlDomLoader::load('<note><to>Tove</to><body>Hi</body></note>', $config);
        $this->assertSame('note', $dom->documentElement?->nodeName);

        $this->expectException(XmlParsingException::class);
        XmlDomLoader::load('<note><body>Hi</body></note>', $config);
    }

    /**
     * The DOCTYPE of the document cannot replace the Config DTD, nor make the loader read another file.
     *
     * @throws Exception
     */
    #[Test]
    public function ignoresTheDoctypeOfTheDocumentWhenAConfigDtdIsSet(): void
    {
        $dtd = $this->createTempFile("<!ELEMENT r (a)>\n<!ELEMENT a EMPTY>\n");
        $secret = $this->createTempFile('EXTERNAL-ENTITY-CANARY');

        $dom = XmlDomLoader::load(
            "<!DOCTYPE r [<!ELEMENT r (b)><!ENTITY x SYSTEM \"file://$secret\">]><r><a/></r>",
            new Config(allowDocumentType: true, dtd: $dtd)
        );

        $this->assertStringNotContainsString('EXTERNAL-ENTITY-CANARY', $this->collectNodeValues($dom));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function rejectsTheDocumentWhenTheConfigDtdCannotBeLoaded(): void
    {
        $this->expectException(XmlParsingException::class);

        XmlDomLoader::load('<r><a/></r>', new Config(dtd: sys_get_temp_dir() . '/xdp-missing.dtd'));
    }

    private function createTempFile(string $content): string
    {
        $file = tempnam(sys_get_temp_dir(), "xdp");
        $this->assertIsString($file);
        file_put_contents($file, $content);
        $this->tempFiles[] = $file;

        return $file;
    }

    /**
     * Concatenates the value of every node, entity declarations included.
     */
    private function collectNodeValues(DOMNode $node): string
    {
        $values = (string)$node->nodeValue;
        foreach ($node->childNodes as $child) {
            $values .= $this->collectNodeValues($child);
        }

        return $values;
    }

}
