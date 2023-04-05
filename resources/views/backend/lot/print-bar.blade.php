<style>
    
    div{
        /* width: 17%; */
        display: inline-block;
        text-align:center;
        margin-right:20px;
        margin-top:27px;
		width:3.4cm;
		border:1px solid;
		height:1.8cm;
		border-radius:10px;
    }

    .div{
        //width: 1cm;
        display: block;
        text-align:center;
        margin-top:-12px;
        margin-bottom:2px;
    	border:none;
    }

    img{
    	padding:15px;
        width:3cm;
        //height:18px;
    	height: .5cm;
    }
@page {
	margin-top:30px;
	margin-left:10px;
	margin-right:10px;
    text-align:center;
}
</style>

<?php

    // <img src="data:image/png;base64, {!! base64_encode(QrCode::format('svg')->size(250)->generate($sealed->code)) !!}">

?>

@foreach($sealeds as $sealed)
    
    <div>
        @php
            $generatorPNG = new Picqer\Barcode\BarcodeGeneratorPNG();
        @endphp
        
        <img src="data:image/png;base64,{{ base64_encode($generatorPNG->getBarcode($sealed->code, $generatorPNG::TYPE_CODE_128)) }}">
        <div class="div" style="font-size:14px">{{$sealed->code}}</div>
        
        @php
           // break
        @endphp
    </div>
@endforeach

<script type="text/php">
    if ( isset($pdf) ) {
        $x = 10;
        $y = 800;

        
    
        $text = "Lot N°{{$lot->num}} Créé le {{date('d/m/Y H:i:s',strtotime($lot->created_at))}} par {{$lot->user->lastname ?? ''}} {{$lot->user->firstname ?? ''}} - {{$departement->name ?? ''}}";
       // $text = '';
    	$font = $fontMetrics->get_font("helvetica", "bold");
        $size = 11;
        $color = array(0,0,0);
        $word_space = 0.0;  //  default
        $char_space = 0.0;  //  default
        $angle = 0.0;   //  default
        $pdf->page_text($x, $y, $text, $font, $size, $color, $word_space, $char_space, $angle);
        $x = 500;
        $y = 800;
        $text =  "{PAGE_NUM} sur {PAGE_COUNT}";
        $pdf->page_text($x, $y,$text, $font, $size, $color, $word_space, $char_space, $angle);
    }
</script>


