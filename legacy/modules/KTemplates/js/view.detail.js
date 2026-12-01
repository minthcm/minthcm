// Mint start #201176
// Both previews go through the KTemplates preview action, which checks access. The HTML preview used to
// load the stored template file directly (URL saved in the "preview" field), which bypassed those checks
// and broke when the legacy application moved under /legacy.
function getPreviewUrl( format )
{
   var m_name = document.getElementById( 'relatedmodule' ).value;
   var template_id = document.getElementsByName( 'record' )[0].value;
   var url = "index.php?module=KTemplates&action=Preview&query=true&sugar_body_only=1&template="
           + encodeURIComponent( template_id ) + "&module_name=" + encodeURIComponent( m_name );
   if ( format === 'html' ) {
      url += "&format=html";
   }
   return url;
}
// Mint end #201176

$( document ).ready( function ()
{
   $( '#preview_label_span' ).append( '<br>' );
   $( '#preview_label' ).append( '<br>' );

   changeToHTML();
} );

function changeToPDF()
{
   td = document.getElementById( 'preview' ).parentNode;
   td.children[1].src = getPreviewUrl( 'pdf' ); // Mint #201176

   var label = 'Switch to HTML';
   if ( typeof SUGAR.language !== 'undefined' ) {
      label = SUGAR.language.get( 'KTemplates', 'LBL_SWITCH_TO_HTML' );
   }

   if ( document.getElementById( 'preview_label_span' ) != null )
   {
      $( '#preview_label_span' ).append( '<a href="#" onclick="changeToHTML();$(this).remove();" >' + label + '</a>' );
   } else if ( document.getElementById( 'preview_label' ) != null )
   {
      $( '#preview_label' ).append( '<a href="#" onclick="changeToHTML();$(this).remove();" >' + label + '</a>' );
   }

}

function changeToHTML()
{
   td = document.getElementById( 'preview' ).parentNode;
   td.children[1].src = getPreviewUrl( 'html' ); // Mint #201176

   var label = 'Switch to PDF';
   if ( typeof SUGAR.language !== 'undefined' ) {
      label = SUGAR.language.get( 'KTemplates', 'LBL_SWITCH_TO_PDF' );
   }
   if ( document.getElementById( 'preview_label_span' ) != null )
   {
      $( '#preview_label_span' ).append( '<a href="#" onclick="changeToPDF();$(this).remove();" >' + label + '</a>' );
   } else if ( document.getElementById( 'preview_label' ) != null )
   {
      $( '#preview_label' ).append( '<a href="#" onclick="changeToPDF();$(this).remove();" >' + label + '</a>' );
   }

}
