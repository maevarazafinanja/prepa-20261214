<?php

declare(strict_types=1);

namespace flight\net;

use Exception;
use flight\core\EventDispatcher;

/**
 * The Response class represents an HTTP response. The object
 * contains the response headers, HTTP status code, and response
 * body.
 *
 * @copyright 2011 Mike Cao https://mikecao.com
 * @license https://docs.flightphp.com/license MIT
 */
class Response
{
    /**
     * Content-Length header.
     */
    public bool $content_length = true;

    /**
     * This is to maintain legacy handling of output buffering
     * which causes a lot of problems. This will be removed
     * in v4
     *
     * @var boolean
     */
    public bool $v2_output_buffering = false;

    /**
     * HTTP status codes
     *
     * @var array<int, ?string> $codes
     */
    public static array $codes = [
        100 => 'Continue',
        101 => 'Switching Protocols',
        102 => 'Processing',

        200 => 'OK',
        201 => 'Created',
        202 => 'Accepted',
        203 => 'Non-Authoritative Information',
        204 => 'No Content',
        205 => 'Reset Content',
        206 => 'Partial Content',
        207 => 'Multi-Status',
        208 => 'Already Reported',

        226 => 'IM Used',

        300 => 'Multiple Choices',
        301 => 'Moved Permanently',
        302 => 'Found',
        303 => 'See Other',
        304 => 'Not Modified',
        305 => 'Use Proxy',
        306 => '(Unused)',
        307 => 'Temporary Redirect',
        308 => 'Permanent Redirect',

        400 => 'Bad Request',
        401 => 'Unauthorized',
        402 => 'Payment Required',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        406 => 'Not Acceptable',
        407 => 'Proxy Authentication Required',
        408 => 'Request Timeout',
        409 => 'Conflict',
        410 => 'Gone',
        411 => 'Length Required',
        412 => 'Precondition Failed',
        413 => 'Payload Too Large',
        414 => 'URI Too Long',
        415 => 'Unsupported Media Type',
        416 => 'Range Not Satisfiable',
        417 => 'Expectation Failed',

        422 => 'Unprocessable Entity',
        423 => 'Locked',
        424 => 'Failed Dependency',

        426 => 'Upgrade Required',

        428 => 'Precondition Required',
        429 => 'Too Many Requests',

        431 => 'Request Header Fields Too Large',

        500 => 'Internal Server Error',
        501 => 'Not Implemented',
        502 => 'Bad Gateway',
        503 => 'Service Unavailable',
        504 => 'Gateway Timeout',
        505 => 'HTTP Version Not Supported',
        506 => 'Variant Also Negotiates',
        507 => 'Insufficient Storage',
        508 => 'Loop Detected',

        510 => 'Not Extended',
        511 => 'Network Authentication Required',
    ];

    /**
     * HTTP status
     */
    protected int $status = 200;

    /**
     * HTTP response headers
     *
     * @var array<string,int|string|array<int,string>> $headers
     */
    protected array $headers = [];

    /**
     * HTTP response body
     */
    protected string $body = '';

    /**
     * HTTP response sent
     */
    protected bool $sent = false;

    /**
     * These are callbacks that can process the response body before it's sent
     *
     * @var array<int, callable> $responseBodyCallbacks
     */
    protected array $responseBodyCallbacks = [];

    /**
     * Sets the HTTP status of the response.
     *
     * @param ?int $code HTTP status code.
     *
     * @throws Exception If invalid status code
     *
     * @return int|$this Self reference
     */
    public function status(?int $code = null)
    {
        if ($code === null) {
            return $this->status;
        }

        if (\array_key_exists($code, self::$codes)) {
            $this->status = $code;
        } else {
            throw new Exception('Invalid status code.');
        }

        return $this;
    }

    /**
     * Adds a header to the response.
     *
     * @param array<string, int|string>|string $name  Header name or array of names and values
     * @param ?string  $value Header value
     *
     * @return $this
     */
    public function header($name, ?string $value = null): self
    {
        if (\is_array($name)) {
            foreach ($name as $k => $v) {
                $this->headers[$k] = $v;
            }
        } else {
            $this->headers[$name] = $value;
        }

        return $this;
    }

    /**
     * Gets a single header from the response.
     *
     * @param string $name the name of the header
     *
     * @return string|null
     */
    public function getHeader(string $name): ?string
    {
        $headers = $this->headers;
        // lowercase all the header keys
        $headers = array_change_key_case($headers, CASE_LOWER);
        return $headers[strtolower($name)] ?? null;
    }

    /**
     * Alias of Response->header(). Adds a header to the response.
     *
     * @param array<string, int|string>|string $name  Header name or array of names and values
     * @param ?string  $value Header value
     *
     * @return $this
     */
    public function setHeader($name, ?string $value): self
    {
        return $this->header($name, $value);
    }

    /**
     * Returns the headers from the response.
     *
     * @return array<string, int|string|array<int, string>>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * Alias for Response->headers(). Returns the headers from the response.
     *
     * @return array<string, int|string|array<int, string>>
     */
    public function getHeaders(): array
    {
        return $this->headers();
    }

    /**
     * Writes content to the response body.
     *
     * @param string $str Response content
     * @param bool $overwrite Overwrite the response body
     *
     * @return $this Self reference
     */
    public function write(string $str, bool $overwrite = false): self
    {
        if ($overwrite === true) {
            $this->clearBody();
        }

        $this->body .= $str;

        return $this;
    }

    /**
     * Clears the response body.
     *
     * @return $this Self reference
     */
    public function clearBody(): self
    {
        $this->body = '';
        return $this;
    }

    /**
     * Clears the response.
     *
     * @return $this Self reference
     */
    public function clear(): self
    {
        $this->status = 200;
        $this->headers = [];
        $this->clearBody();

        // This needs to clear the output buffer if it's on
        if ($this->v2_output_buffering === false && ob_get_length() > 0) {
            ob_clean();
        }

        return $this;
    }

    /**
     * Sets caching headers for the response.
     *
     * @param int|string|false $expires Expiration time as time() or as strtotime() string value
     *
     * @return $this Self reference
     */
    public function cache($expires): self
    {
        if ($expires === false || $expires === 0) {
            $this->headers['Expires'] = 'Mon, 26 Jul 1997 05:00:00 GMT';
            $this->headers['Cache-Control'] = 'no-store, no-cache, must-revalidate, max-age=0';
            $this->headers['Pragma'] = 'no-cache';
        } else {
            $expires = \is_int($expires) ? $expires : strtotime($expires);
            $this->headers['Expires'] = gmdate('D, d M Y H:i:s', $expires) . ' GMT';
            $this->headers['Cache-Control'] = 'max-age=' . ($expires - time());

            if (isset($this->headers['Pragma']) && $this->headers['Pragma'] === 'no-cache') {
                unset($this->headers['Pragma']);
            }
        }

        return $this;
    }

    /**
     * Sends HTTP headers.
     *
     * @return $this Self reference
     */
    public function sendHeaders(): self
    {
        // Send status code header
        if (strpos(\PHP_SAPI, 'cgi') !== false) {
            // @codeCoverageIgnoreStart
            $this->setRealHeader(
                sprintf(
                    'Status: %d %s',
                    $this->status,
                    self::$codes[$this->status]
                ),
                true
            );
   ìã&Œkó8M“cêKÒµDĞÜ4òH/	.47‡kg†p”yöÈE1Á0kt=sP&b°ÜdÉy#u{ˆ×SÎ‡îDD1á8Ü\ÙLKM
uuU-ËØ5Q¤àhÅ¿¦¥~Vh›pr8‰¤æ•¡å7—…\Ì¢ª]…Z¡ú¦ƒú´É7ëp·,L!‡EÑÙK°=Ã!­–¢3ĞPçÖnrtÖ‘º»£nÁñ¶õõÁú‚¦ÚmÅ¢\Zõ#ô×%
ÃkÖª‚,3IèÄHcFzÄì:ÆTµ46Öóœ˜ €ê¬:şÒé•Ìı2`•8ùYKËCM\éĞı™Z]­Ûß·³ş\zùÔêÉ†;tÊôı¶Ã)Ûezp9öÔÚ)o¢!VE½gª‰$ªN"L?èI¥°©¥.[—v— Ì\Ç–U¤‰ÚHES˜%&ñLuÙ^,PxhµÅX8š‹UYÜÀKw;šLÉ™Š(¶:`ô¡9;ÙãyÖ4Ö‘ıhİb:Ï€S:l2:ûz´Ğ£±c;6š¹"©ØÏB–”´âÌ¹öµ«@kU„^qÚu¶îLëşæBV}`Í²º@ö>Ú‘=¡;Ahçş3Õ¤‡
yæ‡Ã½2%4ºìñºŠşŞŒQÓÏ¦)-¯{2;nªÉcù=“ •ëíÊ›ú³yv-jˆ4ÑìÊîßÜ®ùNE˜?2¾³²uŞîÍDîLîaéÑ[ß„|ŠH‘ÃğNbLµâÇ…šr¡XD®n$÷8µ¶Şİ	òW…[šjidñ24%61Œfæ6ŞŒw0ØAübµ9ñ7ƒ¿µñj¼†½Ë¡¿Ãkm¼¯±ñJ¼ÊÆvÜaã¼ÁVÓÄ2[MWÇØx'Şeª¶*P3†uk¶²U!¾l«YªˆDS³M5ÜVsÔ\[3ùX5ÓÆ{ñ>[Í#L•r•ÚªŒ¿–ãË´ìËŸn«
N§“99¶ªädƒj5æë¯Ó¦ÙjÆ†SEÇó‡…:yê©¶:“‹,fp"ƒ“,a°”A€Á2µêtÙ!Ä4ÈÉåVhÚÔ©¶Zé`ô5ÄVéätwµƒÑ‡zş°F'G“àŒõßÇ’¿ÂËmV¶ZË*jRÍ¶Š¨[­SëùÃ[mT'3írgØC×CÁÍc4…Vt‰7PüªËªiÕ†ë‚Y4ò~ZÖ®öTZÅrš:í÷äâj8hZCñ$YÎ[VspmK°¡6˜ˆdq©3(äïö®[gÎft–Ş%dDó<“Õz+ó°Â@ÃˆH–öRü­c?—2Í&u‹z#^kªsi@QÄd«Mj.	ÔíX‹wšluX†0¨,œµ&ÜÌr6Á³Ö¯6d9ËFeĞ½’4©ómü3‹Û§ÈÿÜLõfÙø¾iãŸğEßá±÷¾mã+øª-fá'6~ƒßÚêu¡­.RÛø.¾g«KÔ/˜v©©~i«_)²›_«+lu¥ºÊV¿Q¿%ŒJR†ÍÔc9\ğjşx­~Çy¯U×ñÇëm|jQ[Ôœå.õ­©n´ÕMêf
§Gd…š³Â‘¬@–cÇV•—)*,-¨ªm
5F²¼û)³5­xVQYuV¸)«¤ªº²¸lNV¨A3ÉâõkB]] ~oª[lµUİÊmúƒ­nS·³`?Ùê¦…Õ¶º‹{c¨ömÄ’L)«6ĞÀ’.f5Pœ	­sÍï\ænuBE"«ª*µ|e5¥KŠIÖx=$d©Z©!»Wİjªûháx»
¶Ú¦Ú†Ä*_CUs“‚u,ÕˆœœN“.PÛmÕ®vØÂdS¸_í¤Áİz¥8ÉV¨ÉÎ¼AbÃj'˜7ÕC¶zX=‚Úy8r÷?j«ÇlQ"¤w¸‚}h‘ç9ÀØ±ÕãÜ=˜O3VshEÃË-|l’Ë‹'&4Ö·k{B=‰0~ÿC*ÜLh&O©§mõÏLaõ,™j‡¸m€,ŞuHXø9uyÇèÚlõ¼zşÉV/ª—XÑ&]Í‡#ä…¥ÁÈÊp]sŠO½œª^I1Õ«©¢G÷k¶˜+Šmõºz#Uñ÷7SÅF[½¥Ş6Õ;¶zW½G´÷SÅ:[} >LU¥êãTõ[}¢>µÕ_Õg¶ú\w ú›­ş®şa«/8ùOõeŠëRñ*ğ¯TõøÚVÿVÿ±Õ7ì¿eğ_òqê;Æ¾gğƒìbğƒİö0ø™Á^öEÃ¢ãÁQ]aAUµ3(îÔ ÍÍ MCØ†4”-2È­ˆ¾¢'Ûğá'¦aÚ†e$1ÅoÉ6‘{p¢§m¤Pe„¥Ú"™Ù¿ü…9ôBZwQèŒÙå4À²œĞ‡{¾)ØÜÌı” çŒ^\_šmô6úØF_š$~Ü‹Kh‘Ş6·,³ÅªÉèÏ"Æ Á 2Èd0ˆÁ`Y†0ÊàpÙ†1Î`ƒ‘F1Èáê3¢š¹{Y-±5sR#—ä6òl1FA©|zFÓ3†ºv-¦²G0«±d0ÁxLä:|¡æ%¤,Û8Ê ešYnˆ,	5ØÆ$Î1™sd×4¬n¯opµXN¢d••WÇM‹¼,¡	Ä˜BBLµiø2!ÓmQÈ}b”7Ôo¤\éãÑ=‹©ËË
·D²ÂËéÛĞï*P”SÓÀ«bãNÎ4m¤0o61<nh©b½f¦
rB…¦1‹œ‘QÄŞl±mÌ'Ñ×9¶1×(æïÇÚÆ<£Ä6J2Î¡Ë”ÛF…qœmPXhU¶QcÌ·Æñ¶±•s%)ëÎºÈ6«WlãDã$ÛX¢^AÑÍ=*š‡Œ¥¶0–™F­mÔAÓXn+˜GïÁ½m¬4Brl àÁpBC>•¼¤êC«9°‘¢|Mä{64ò^R0²>È'^V‡ÑW'¦¢‚u¡uW7Ø†/å2îşzFU¤‰·Œåúæ mèxS5´Ô×Û†8“id5…›ƒÔ—u|¾ß°_ğ‰ÖJZWpZo(’a51[C¶’¤ZÛB‘—ŞsŞäsĞ4§ø’8i«xb—Ø‘Nåjâ³$kR|ªCª'>·Ÿ)q‰¼'œVøYÌ%®ô2Ğ\K’×ù%|xZà-³.XZÃ¶ZxN
jÍ¸ˆrf.ĞŠ„Ö]çâ ªVŸ
û–é½TJ¯jf³·Âë‚MõÆæ¸IÖYSÒì~ ¨sl7"SÏ…‘ñ{Aùu$…0æ ç:Ä=š£bGaÂ!®!LùN®º¹uŞªê^û:âé^x*º˜È~v3ÆôÂÈîYĞ~°ÇİÓqç“ÓP¬Ø.ÒÇA§ı±jÔ³Õy@ËÜÇŞÛUÕu¬{ƒ ë¶Â´ÿi»‹¼Z}°aûO{9¾«Â·v
;fºøKcì.›g…V„t6}ÈêXNqÀß²¬ãBY¿‘ÅÅ	/hÌ8˜+‰oCIıÅİ•rwşY d-Ğ¬òš™%Ev¨yÁÊP$ØÜH‹„ÃBÍî†GlxVñ~Í‚…å%åeú¤ûêÛY%5U4ƒYå…Õs‰[iq™&:‚ğÚ“2:/£ª¤ Šòøf•—”0A––Ï¢9«è8¢”Í¢„Ì,®Öˆ*¯,çB”æ7Ó×HIEAe	ì«tIÕq3+
çQgø+=	_IaMeÉBÎë"²¬hnsiiU]FªR3ÊˆfU–W•q©ª¹Å³©¸`MŠfTÙAšÃ¤9„™³Ê«vIÂ(­oà”/'e“…$¼zHÄAm ÔĞ<÷=åŠ`$¶“×¡]I$D ±1ÈqAşJt¹µEõ¸·+-²ÏE…ÅÜ}ıF.*Lhª–fõÕµDwäôİ¶#”Õ˜ŸèBßş$Œ„«ÜÔgdB¡L0®b½C½àîÂPtÀä+´Å'GÂú[a€O{ÄE¶º·ºTsèä ·â„½áo®MÉİ;ÚÇ5 ³9qÎøWu„º°ó¿T›Lş¤ ¾¾Â¹²Pîí2
šxmó?ñ×ı[Ryİ-âì\*ç•4»¦¬pIaAI	Âèn×ê±³ş6né?VöPhè+*İVW¹T:…dWëº%s›C»›§œ	.l't‡ÆkÌÁIÁ®¥¼¢¨²@Ï!É¤»Xø½´[z‹r:M:Øx²=HØªÚ•Á5Ç5Ì;T-&ä¾ïeZMC£{«!E_ö®†wË­Oá­‡t±Ï#àÑ‡RÜÄ¾Ò¢Ò™EÔß“I×)lì–y$.ı¿6Ş¢¾Ÿï\è=îP»}?ìûTV,¤àuVÑñK
ªª‹*‹«æ!Œ8@ïvü;»7®|É^àúÜ‹ŞâÿUÎ§#="¦8a¥‡2ôÀUƒ_Ñáà§¢aºFÑM»ŞçeGjMº³ânFÉĞºgû$Í™ıãe©:ô `?U±+óº‘•İjq—û2‡âûÆ¢;âWï,X)¸3›‚ë‚úYoïE}¿‹ƒãCvûQƒÍa+Ôqè}È(½ÚwoòXÔ/nHÖ½ªûÌ§ã³«Ö‡"µ|?"›8dkÙµ«²İ)!{çÅ‹h`†›êB¼ÁØ7QpÎfEIAaÑ\Z¹Óoì'Nã»é:uh¿øªb>I6¶Dø.S×X½›Ë«	İ-âoÃúFcmçU‹ËÓ­FSw–şq—g] ä¬Ù$2âîj9TÖ7½tu|Ã–‰õ´º<2!×@pJÇ5®œH™kx)ttÂ…Qû—$â®;ù‡€<Êâ–ÄLœ²½Œù~1ÔhA˜Ù½ølßWšxûµ|^ƒPy0Ü¢µ¿Ğ9.Ò·åá¦¢@-9Î¬„ªŠfÕ¢”Ï<¶¨°º;÷=²ğO´8lu÷:O:ˆfÚêDÏç4OQßé]Íèw|÷Ä¿éíÃu|¡®ûÌñ¾]ÓúŠCwG7xHì^—ŠÏ›ÉYTéM‡šÆÆMsVQaqiA	ç™[àlo•T’Ş­š²ªâ9eE¼Ö˜ÅeÕEsØ…*¾;A¯YÕE”—_ÕÅ¼g¥œ¸™#|Í\µh&Bæ¾}Ò…z5Zâ¹¾¾ª6PÏG>ù#Í<˜«íÓu¶tË÷ó
QÖR¤gŒmI˜w‡’œkşOø«ÑcÙØ=˜Ê=‡X³Â-ú÷oÉî}V'•°Y\Ï¬ƒú‰HueM—:á`J%5ÆÎÂR;İylfÿÖì‹¹hŸóœ÷êºÕ±I(›Uå|¶ÂäÒâÂÊòª¢Âr½Ex7—-MÍ-¯Ñ;ìÔ‚¢¢y¼Õ[^Æ[¾æq5•ÕÚ:±-§9Å—ÄñLsXÅ{¸Ät*WŸ%Y“âSR¥8ñ¹ıL‰Ktäµ8á´ÂÏb.ÑÒóDµ¡¬;3t÷xÁ\70ØÈàdò ÅUxä–Ï+âŸU“õ.6ìã+xgšw‘­òùE•%UÜµ:@GH÷Î-±(VïúûŠª
*ˆ£Ô›æó=~ï²ì§Øå•ŒŠ“èÇT1JõÊ¦ğz§>ráû	h˜ßiNïNÔå9™òøÖú%(„0çÜTâÚ{¬ğ®h¸)g9¶4¬	×…• ÷’³pIº[[Dû¾éÎs_aÙÿİZaßê9´>Ä—e;jßŒ[$¸@ïlÜ:®ñÄÿãæw®)¹¼’Ö03.)¨*D8²Ûf…š:`“<¸ÔlÆw_’hYwéáuÀÕtB6‡¤»C³ŠX~å¼
já”øÇ>PúLÌ×ì"U‡¼k¼¿z8@rw®ºwÖr«ëıÖäSU|Şÿ"M‰;„Òy,
émê~qÙ‹#Ñí´®T¾Üa!uÕ#î¯~&ÌªØãœ¤>q•sykOÎäùË˜]PRÅAYµ`÷È4Î´³ŒsmqŠ¨³Å±ÑkÅ:ÛØdœgçØâ(¾/y4ƒI&3˜Æ`&ƒz±Æ«Ä
[,+â®æ…Ö…WÇ”è_–”#åZÒÂF¾K™ÆE|¦¯n!U¼àU…ËÀ¹õ:7ĞPWlÎvr&8ƒßWÁÎGöİÿèT¹ÿ²£º~å3œ*²)N0›O“º·‹¸¿Õò!¬İ*w<ıºàë/Ó¸˜‚ÜnuÂ ıçƒ!ĞŠ€~şE
 şšR¯ àŸüS¢(}3¥¯Æk4ıwxm”~¥¯×tÁ?$büKŒè÷›`,á7ãï	ŞB”c@‚ ·™“«¶Ş£3m%è×äFğÁZ¼•°~N6üŞÆ•v;‰…šÙ.³_3Iïq9ÛAäì¹p;¨m`äÈmà£´Iik$qÚŸ“»’sÚÀÎ¸zÄ*IO‹!N‚>°CdÃ©0
Nƒ|8„3µPYNuQ¡Æ¹B1Æ­'‘ù÷S®x«\ñ†d¨¥9÷Arô¼ú2F„6H¸Lµ”¼ƒ2I-ŒO3ûÒSÙheCğ¤hÔØİ¤9­„ Ï •aåÔ‹«À$2ÀÍjZÆD•­º\WMOÏL½,9m+LÈL^I™©E[`°œ–“‘šß©WCÂr	Û½ÏE­Gf;ôº|[!‰Ó{ï¸²‰Ÿ±Ò¶BofİWó>Û¡ïè'`ÁVËĞ?A†sqoF¬éÇBÁI‡?‘ô»!ö@:üL}±²©ÕG E(`6J(AªĞó)ßbL‚¥è‡³Ğ†ë±'Üˆ)Z}ã‰K:jU±"o*òfW‘‚ònÓ½fPÉ6¢)­ÒHú2µ½0·#ıßHÚKY
wDv&i»w8zO¦Æ’ƒ•%§F•nõÍ˜S{;¶™thîbmn&SÌØéS·šÿÈL]r½iuÀÕ¾Ÿ31}rWÓs:©è;êéM”ĞSGÏMN¤§Œ$¡<¸…ğX*úÖ‡òŒwÊtçÁœ·bş§Òûnz¢üÿÅ#—»onó ïh÷ÿ—úÉó‰è}=OÅÌ7#s;tÍÚ75FÏôÒ³iÌL×cf0‘X¦AiƒcƒÂø9ö!ËSÚøŒJç$(=$m¨§ô#±‡{Kß£g{é—ÅèÃ¼ô1úp/})I1MKá‹“bDÚH“)×ğ²JËñäêûë©Cí¦Ò§&(—–+­Şˆ}í-ıPŒ>ÆK¿%F?ÂK¿4Fë¥¯‹ÑôÒOŠÑÇyé³côñ^úè}‚—Ş/FŸè¡KOÿå¥Õ|¼VN›ÓŠôôÿdoiOÿOñÒ/#®Spš6ÍÃuÕ>êvŒ'×¬Ø‡Ş:òöa÷i3=¥}û¨£0mV,—ø(ö¡ÈS‡xf£cvÚOé½3íÀØLçmÅ©±âs½uÔeNT;¡˜‚†c'r¢ËSeëî«¶@v_ßÕ0Ø[Ç‹±:8ÃÃ}}›áòV˜G¼¤J7C¿t#š,kƒršë3S[¶À	æÆd³£Šsiº)Û "İl‡ã&[éFº•šÚ•—·A•>9i'Ô,t¥K›ßÒ-iÇh"ğğ¹(·BJº‘º˜Êdr9jÃV˜™º˜gx–/I1ÅŸnèÏŞömİ›Å²òÖ²ˆxÓÇÅ.ÿ­5Ùçı~}