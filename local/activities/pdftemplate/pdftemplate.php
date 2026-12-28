<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use TCPDF;
use Dompdf\Dompdf;
use Dompdf\Options;
use Local\Tools\Plugin\Logger;

/**
 *
 */
class CBPPdfTemplate extends CBPActivity
{
    /**
     * Undocumented function
     *
     * @param string $name
     */
    public function __construct($name)
    {
        parent::__construct($name);

        $this->arProperties = [
            'Library' => 'DOMPDF',
            'Variables' => [],
            'TemplatePath' => '',
            'TemplateHtml' => '',
            'TemplateFile' => 0,
            'Orientation' => 'portrait',
        ];

        // $this->SetPropertiesTypes([
        //     'Variables' => ['Type' => 'string', 'Multiple' => true],
        //     'TemplatePath' => ['Type' => 'string'],
        //     'TemplateHtml' => ['Type' => 'string'],
        //     'TemplateFile' => ['Type' => 'integer'],
        // ]);
    }

    /**
     * Undocumented function
     *
     * @return integer
     */
    public function Execute(): int
    {
        $root_path = rtrim($_SERVER['DOCUMENT_ROOT'], '/');
        $html_content = '';

        if ($this->TemplatePath) {
            $variables = [];

            foreach ($this->Variables as $values) {
                $field = array_shift($values);
                $value = is_null($values[0]) || count($values) > 1 ? $values : $values[0];

                if (is_object($value)) {
                    $value = (string) $value;
                } else {
                    if (isset($value['TEXT'])) {
                        $value = $value['TEXT'];
                    } else if (is_array($value)) {
                        $separate = ', ';

                        $prepared = array_map(function ($item) use (&$separate) {
                            if (!is_numeric(trim($item)) && preg_match('/^user\_/', $item) < 1) {
                                $separate = ' / ';
                            }

                            return is_object($item) ? (string) $item : ($item['TEXT'] ?? $item);
                        }, $value);

                        $value = implode($separate, $prepared);
                    }
                }

                $variables[sprintf('#%s#', $field)] = htmlspecialchars((string) $value);
            }

            $content = str_replace(array_keys($variables), array_values($variables),
                file_get_contents(sprintf('%s/%s', $root_path, ltrim($this->TemplatePath, '/'))));

            file_put_contents($path_tmp =
                sprintf('%s/upload/tmp/_%s_pdf_activity.php', $root_path, time()), $content);

            if (is_file($path_tmp)) {
                ob_start();

                include($path_tmp); // with php expressions

                $html_content = ob_get_clean();

                unlink($path_tmp);
            }
        } else if ($this->TemplateHtml) {
            $html_content = $this->TemplateHtml;
        }

        if ($html_content) {
            $file_path = sprintf('%s/upload/tmp/%s.pdf', $root_path, substr(md5(time()), 12, 6));

            if ($this->Library === 'TCPDF') {
                $this->buildDocumentByTcPdf($file_path, $html_content);
            } else {
                $this->buildDocumentByDomPdf($file_path, $html_content);
            }

            if (is_file($file_path)) {
                $this->TemplateFile = \CFile::SaveFile(\CFile::MakeFileArray($file_path), 'templates/pdf');

                unlink($file_path);
            }
        }

        return CBPActivityExecutionStatus::Closed;
    }

    /**
     * Undocumented function
     *
     * @param string $documentType
     * @param string $activityName
     * @param array $arWorkflowTemplate
     * @param array $arWorkflowParameters
     * @param array $arWorkflowVariables
     * @param array $arCurrentValues
     * @param string $formName
     *
     * @return string
     */
    public static function GetPropertiesDialog(
        $documentType,
        $activityName,
        $arWorkflowTemplate,
        $arWorkflowParameters,
        $arWorkflowVariables,
        $arCurrentValues = null,
        $formName = '',
        $popupWindow = null
    ): string
    {
        $runtime = CBPRuntime::GetRuntime();

        $arCurrentActivity = &CBPWorkflowTemplateLoader::FindActivityByName($arWorkflowTemplate, $activityName);

        if ($arCurrentActivity['Properties']) {
            $arCurrentValues = $arCurrentActivity['Properties'];
        }

        if (empty($arCurrentValues['Variables'])) {
            $arCurrentValues['Variables'] = [['NAME', '{=Document:NAME}']];
        }

        return CBPRuntime::GetRuntime()->ExecuteResourceFile(__FILE__, 'properties_dialog.php', [
            'formName' => $formName,
            'arCurrentValues' => $arCurrentValues
        ]);
    }

    /**
     * Undocumented function
     *
     * @param string $documentType
     * @param string $activityName
     * @param array $arWorkflowTemplate
     * @param array $arWorkflowParameters
     * @param array $arWorkflowVariables
     * @param array $arCurrentValues
     * @param $errors
     * @return boolean
     */
   public static function GetPropertiesDialogValues(
        $documentType,
        $activityName,
        &$arWorkflowTemplate,
        &$arWorkflowParameters,
        &$arWorkflowVariables,
        $arCurrentValues,
        &$errors
   ): bool
   {
        $runtime = CBPRuntime::GetRuntime();

        $arCurrentActivity = &CBPWorkflowTemplateLoader::FindActivityByName($arWorkflowTemplate, $activityName);
        $arCurrentActivity['Properties'] = $arCurrentValues;

        return true;
   }

    /**
     * Undocumented function
     *
     * @param array $arTestProperties
     * @param CBPWorkflowTemplateUser|null $user
     * @return array
     */
    public static function ValidateProperties($arTestProperties = [], CBPWorkflowTemplateUser $user = null): array
    {
        $arErrors = [];

        return array_merge($arErrors, parent::ValidateProperties($arTestProperties, $user));
    }

    /**
     *
     * @param string $path
     * @param string $content
     * @return void
     */
    protected function buildDocumentByTcPdf(string $path, string $content): void
    {
        $orientation = 'P';

        if ($this->Orientation) {
            $orientation = $this->Orientation === 'landscape' ? 'L' : 'P';
        }

        $builder = new TCPDF($orientation, 'mm', 'A4', true, 'UTF-8', false);
        $builder->setPrintHeader(false);
        $builder->setPrintFooter(false);
        $builder->SetMargins(10, 10, 10);
        $builder->setImageScale(PDF_IMAGE_SCALE_RATIO);
        $builder->AddFont('freeserif');
        $builder->SetFont('freeserif');
        $builder->AddPage();
        $builder->writeHTML($content);
        $builder->Output($path, 'F');
    }

    /**
     *
     * @param string $path
     * @param string $content
     * @return void
     */
    protected function buildDocumentByDomPdf(string $path, string $content): void
    {
        $options = new Options();
        $options->set('defaultFont', 'Times New Roman');

        $builder = new Dompdf($options);
        $builder->setPaper('A4', $this->Orientation ?: 'portrait');
        $builder->loadHtml($content);
        $builder->render();

        file_put_contents($path, $builder->output());
    }
}