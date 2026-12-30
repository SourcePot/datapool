<?php
/*
* This file is part of the Datapool CMS package.
* @package Datapool
* @author Carsten Wallenhauer <admin@datapool.info>
* @copyright 2023 to today Carsten Wallenhauer
* @license https://www.gnu.org/licenses/agpl-3.0.html AGPL-v3
*/
declare(strict_types=1);

namespace SourcePot\Datapool\Tools;

class PdfDoc extends \FPDF{
    
    // letters missing in the character set of the pdf standard fonts, used if the php extension intl is not available
    private const REPLACEMENT_LETTERS=[
        'Ą'=>'A','Ă'=>'A','Ā'=>'A','Ć'=>'C','Č'=>'C','Ď'=>'D','Đ'=>'D','Ę'=>'E','Ě'=>'E','Ē'=>'E','Ė'=>'E','Ğ'=>'G','Ģ'=>'G','İ'=>'I','Ī'=>'I','Į'=>'I','Ķ'=>'K','Ł'=>'L','Ľ'=>'L','Ļ'=>'L','Ń'=>'N','Ň'=>'N','Ņ'=>'N',
        'Ő'=>'O','Ō'=>'O','Ř'=>'R','Ŕ'=>'R','Ś'=>'S','Ş'=>'S','Ș'=>'S','Ť'=>'T','Ţ'=>'T','Ț'=>'T','Ů'=>'U','Ű'=>'U','Ū'=>'U','Ų'=>'U','Ź'=>'Z','Ż'=>'Z',
        'ą'=>'a','ă'=>'a','ā'=>'a','ć'=>'c','č'=>'c','ď'=>'d','đ'=>'d','ę'=>'e','ě'=>'e','ē'=>'e','ė'=>'e','ğ'=>'g','ģ'=>'g','ı'=>'i','ī'=>'i','į'=>'i','ķ'=>'k','ł'=>'l','ľ'=>'l','ļ'=>'l','ń'=>'n','ň'=>'n','ņ'=>'n',
        'ő'=>'o','ō'=>'o','ř'=>'r','ŕ'=>'r','ś'=>'s','ş'=>'s','ș'=>'s','ť'=>'t','ţ'=>'t','ț'=>'t','ů'=>'u','ű'=>'u','ū'=>'u','ų'=>'u','ź'=>'z','ż'=>'z',
    ];

    private $header=[];
    private $footer=[];
    private $logo=FALSE;
    protected $B=0;
    protected $I=0;
    protected $U=0;
    protected $HREF='';
    
    public function WriteHTML($html)
    {
        // HTML parser
        $html=str_replace("\n",' ',$html);
        $a=preg_split('/<(.*)>/U',$html,-1,PREG_SPLIT_DELIM_CAPTURE);
        foreach($a as $i=>$e)
        {
            if($i%2==0){
                // Text
                if($this->HREF){$this->PutLink($this->HREF,$e);} else {$this->Write(5,$e);}
            } else{
                // Tag
                if($e[0]=='/'){
                    $this->CloseTag(strtoupper(substr($e,1)));
                } else {
                    // Extract attributes
                    $a2=explode(' ',$e);
                    $tag=strtoupper(array_shift($a2));
                    $attr=[];
                    foreach($a2 as $v){
                        if(preg_match('/([^=]*)=["\']?([^"\']*)/',$v,$a3)){$attr[strtoupper($a3[1])]=$a3[2];}
                    }
                    $this->OpenTag($tag,$attr);
                }
            }
        }
    }
    
    function OpenTag($tag,$attr)
    {
        // Opening tag
        if($tag=='B' || $tag=='I' || $tag=='U'){$this->SetStyle($tag,true);}
        if($tag=='A'){$this->HREF=$attr['HREF'];}
        if($tag=='BR'){$this->Ln(5);}
    }
    
    function CloseTag($tag)
    {
        // Closing tag
        if($tag=='B' || $tag=='I' || $tag=='U'){$this->SetStyle($tag,false);}
        if($tag=='A'){$this->HREF='';}
    }
    
    function SetStyle($tag, $enable)
    {
        // Modify style and select corresponding font
        $this->$tag+=($enable?1:-1);
        $style='';
        foreach(array('B', 'I', 'U') as $s){
            if($this->$s>0){$style.=$s;}
        }
        $this->SetFont('',$style);
    }
    
    function PutLink($URL, $txt)
    {
        // Put a hyperlink
        $this->SetTextColor(0,0,255);
        $this->SetStyle('U',true);
        $this->Write(5,$txt,$URL);
        $this->SetStyle('U',false);
        $this->SetTextColor(0);
    }

    public function setHeader(array $header):void
    {
        $this->header=$header;
    }
    
    public function setFooter(array $footer):void
    {
        $this->footer=$footer;
    }
    
    /**
    * The pdf standard fonts support the character set windows-1252 only, other characters are replaced by a similar letter or "?"
    */
    public static function utf8ToPdf(string $text):string
    {
        $text=mb_scrub($text,'UTF-8');
        if (class_exists('\Normalizer')){
            $text=\Normalizer::normalize($text)?:$text;
        }
        return preg_replace_callback('/[^\x00-\x7F]/u',function(array $match):string{
            $char=mb_convert_encoding($match[0],'Windows-1252','UTF-8');
            if ($char!=='?'){
                return $char;
            } else if (isset(self::REPLACEMENT_LETTERS[$match[0]])){
                return self::REPLACEMENT_LETTERS[$match[0]];
            } else if (preg_match('/^\p{M}$/u',$match[0])){
                // combining accent
                return '';
            }
            $ascii=function_exists('transliterator_transliterate')?strval(transliterator_transliterate('Any-Latin; Latin-ASCII',$match[0])):'';
            return preg_match('/^[\x20-\x7E]+$/',$ascii)?$ascii:'?';
        },$text);
    }

    // Page header
    function Header()
    {
        foreach($this->header as $ruleId=>$rule){
            if ($rule['text']==='[[logo]]'){
                if ($rule['[[logo]]']){
                    $this->Image($rule['[[logo]]'],$rule['x-pos [mm]'],$rule['y-pos [mm]'],$rule['width [mm]'],$rule['height [mm]']);
                }
            } else { 
                $this->SetFont($rule['font'],$rule['fontStyle'],$rule['fontSize']);
                $this->SetXY($rule['x-pos [mm]'],$rule['y-pos [mm]']);
                $rule['text']=self::utf8ToPdf(strval($rule['text']));
                $rule['text']=str_replace('[[pageNumber]]',strval($this->PageNo()),$rule['text']);
                $rule['text']=preg_replace('/{{[^{}]+}}/','',$rule['text']);
                $this->Cell($rule['width [mm]'],$rule['height [mm]'],$rule['text'],0,0,$rule['alignment']);
            }
        }
    }

    // Page footer
    function Footer()
    {
        foreach($this->footer as $ruleId=>$rule){
            if ($rule['text']==='[[logo]]'){
                if ($rule['[[logo]]']){
                    $this->Image($rule['[[logo]]'],$rule['x-pos [mm]'],$rule['y-pos [mm]'],$rule['width [mm]'],$rule['height [mm]']);
                }
            } else { 
                $this->SetFont($rule['font'],$rule['fontStyle'],$rule['fontSize']);
                $this->SetXY($rule['x-pos [mm]'],$rule['y-pos [mm]']);
                $rule['text']=self::utf8ToPdf(strval($rule['text']));
                $rule['text']=str_replace('[[pageNumber]]',strval($this->PageNo()),$rule['text']);
                $rule['text']=preg_replace('/{{[^{}]+}}/','',$rule['text']);
                $this->Cell($rule['width [mm]'],$rule['height [mm]'],$rule['text'],0,0,$rule['alignment']);
            }
        }
    }
    
}
?>