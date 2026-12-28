<?php if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();?>
<tr>
    <td align="right" width="40%" valign="top"><?=GetMessage('BPPT_TEMPLATE_LIBRARY');?>:</td>
    <td width="60%">
        <select name="Library">
            <?foreach (['DOMPDF', 'TCPDF'] as $library):?>
                <option value="<?=$library;?>"<?if($arCurrentValues['Library'] === $library):?> selected<?endif;?>>
                    <?=$library;?>
                </option>
            <?endforeach;?>
        </select>
    </td>
</tr><tr>
    <td align="right" width="40%" valign="top"><?=GetMessage('BPPT_TEMPLATE_ORIENTATION');?>:</td>
    <td width="60%">
        <select name="Orientation">
            <?foreach (['portrait', 'landscape'] as $orientation):?>
                <option value="<?=$orientation;?>"<?if($arCurrentValues['Orientation'] === $orientation):?> selected<?endif;?>>
                    <?=GetMessage(sprintf('BPPT_TEMPLATE_ORIENTATION_%s', strtoupper($orientation)));?>
                </option>
            <?endforeach;?>
        </select>
    </td>
</tr>
<tr>
	<td align="right" width="40%" valign="top"><?=GetMessage('BPPT_TEMPLATE_PATH');?>:</td>
	<td width="60%">
		<?=CBPDocument::ShowParameterField('text', 'TemplatePath', $arCurrentValues['TemplatePath']);?>
	</td>
</tr>
<tr>
	<td align="right" width="40%" valign="top"><?=GetMessage('BPPT_TEMPLATE_HTML');?>:</td>
	<td width="60%">
		<?=CBPDocument::ShowParameterField('text', 'TemplateHtml', $arCurrentValues['TemplateHtml']);?>
	</td>
</tr>
<tr>
	<td align="right" width="40%" valign="top"><?=GetMessage('BPPT_VARIABLES');?>:</td>
	<td width="60%">
		<div id="pdftemplateVariables">
			<?foreach($arCurrentValues['Variables'] as $index => $values):?>
				<table class="pdf-variable">
					<tr>
						<td><input type="text" name="<?=sprintf('Variables[%d][0]', $index);?>" value="<?=$values[0];?>"/></td>
						<td><?=CBPDocument::ShowParameterField('Document', sprintf('Variables[%d][1]', $index), $values[1]);?></td>
					</tr>
				</table>
			<?endforeach;?>
		</div>
		<a href="javascript: void(0);" onclick="BPPTWordtemplateAddVariable()"><?=GetMessage('BPPT_VARIABLES_ADD');?></a>
	</td>
</tr>

<script>
	function BPPTWordtemplateAddVariable() {
		var items = document.querySelectorAll('#pdftemplateVariables .pdf-variable'),
			table = items[items.length - 1];

		if (table) {
			var html = table.innerHTML,
				hash = html.match(/id\=\"(.+?)\"/)[1];

			html = html.replace(new RegExp(hash, 'g'), hash + items.length)
					.replace(/Variables\[\d+\]/g, 'Variables[%d]'.replace(/%d/, items.length));

			document.querySelector('#pdftemplateVariables')
				.insertAdjacentHTML('beforeend', '<table class="pdf-variable">%s</table>'.replace(/%s/, html));
		}
	}
</script>