<?php

use Smartling\Bootstrap;
use Smartling\Helpers\HtmlTagGeneratorHelper;
use Smartling\Services\GlobalSettingsManager;
use Smartling\WP\Controller\ConfigurationProfilesController;
use Smartling\WP\Controller\ConfigurationProfilesWidget;
use Smartling\WP\Table\QueueManagerTableWidget;
use Smartling\Vendor\Symfony\Component\Yaml\Yaml;

/**
 * @var ConfigurationProfilesController $this
 */
$data = $this->viewData;
?>
<div class="wrap">
    <h2><?= get_admin_page_title(); ?></h2>
    <?php settings_errors()?>
    <?php
    $configurationProfilesTable = $data['profilesTable'];
    /**
     * @var ConfigurationProfilesWidget $configurationProfilesTable
     */
    $configurationProfilesTable->prepare_items();

    /**
     * @var QueueManagerTableWidget $cnqTable
     */
    $cnqTable = $data['cnqTable'];
    $cnqTable->prepare_items();
    ?>
    <div id="icon-users" class="icon32"><br/></div>


    <!-- Forms are NOT created automatically, so you need to wrap the table in one to use features like bulk actions -->
    <form id="configuration-profiles-list" method="get">

        <?= $configurationProfilesTable->renderNewProfileButton(); ?>
        <!-- For plugins, we also need to ensure that the form posts back to our current page -->
        <input type="hidden" name="page" value="smartling_configuration_profile_setup"/>
        <input type="hidden" name="profile" value="0"/>
        <!-- Now we can render the completed list table -->
        <?php $configurationProfilesTable->display(); ?>
    </form>
    <p></p>
    <h2><?= __('Crons and Queues'); ?></h2>
    <?php $cnqTable->display(); ?>
    <p>
    <h2><?= __('Log file') . ' (' . __('Connector plugin version:') . ' ' . Bootstrap::getCurrentVersion() . ')' ?></h2>
    <ul>
        <li>
            <a class="button action" href="<?= wp_nonce_url(get_site_url() . '/wp-admin/admin-post.php?action=' . ConfigurationProfilesController::ACTION_DOWNLOAD_LOG, ConfigurationProfilesController::ACTION_DOWNLOAD_LOG) ?>">
                <?= vsprintf(__('Download current log file ( <strong>%s</strong> ).'),[Bootstrap::getCurrentLogFileSize()]); ?>
            </a>
        </li>
        <li>
            <a href="<?= wp_nonce_url(get_site_url() . '/wp-admin/admin-post.php?action=' . ConfigurationProfilesController::ACTION_CLEAN_LOG, ConfigurationProfilesController::ACTION_CLEAN_LOG) ?>"><?= __('DELETE current log file.'); ?></a>
        </li>

        <div class="update-nag">
            <p>
                <?= __("<strong>Warning!</strong><br/>Do not modify the next setting unless you are a Wordpress expert and fully understand the purpose of this setting.<br>"   ); ?>
            </p>
            <p>
                <a href="javascript:void(0)"
                   class="toggleExpert"><strong><?= __('Show Expert Settings'); ?></strong></a>
            </p>

            <div class="toggleExpert hidden">
                <table>
                    <tr>
                        <th colspan="2" class="center">Self-diagnostics configuration</th>
                    </tr>
                    <tr>

                        <th>
                            <label for="selfCheckDisabled">Skip extended environment diagnostics on page load</label>
                        </th>
                        <td>
                            <?=
                            HtmlTagGeneratorHelper::tag(
                                'select',
                                HtmlTagGeneratorHelper::renderSelectOptions(
                                    GlobalSettingsManager::getSkipSelfCheck(),
                                    [
                                        0 => 'No',
                                        1 => 'Yes',
                                    ]),
                                [
                                    'id'   => 'selfCheckDisabled',
                                    'name' => 'selfCheckDisabled',
                                ]
                            );
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th colspan="2" class="center">Runtime logging configuration</th>
                    </tr>
                    <tr>
                        <th><label for="disableLogging">Enable logging</label></th>
                        <td>
                            <?=
                            HtmlTagGeneratorHelper::tag(
                                'select',
                                HtmlTagGeneratorHelper::renderSelectOptions(
                                    GlobalSettingsManager::getDisableLogging(),
                                    [
                                        0 => 'Yes',
                                        1 => 'No',
                                    ]),
                                [
                                    'id'   => 'disableLogging',
                                    'name' => 'disableLogging',
                                ]
                            );
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="loggingPath">Logging Path</label></th>
                        <td>
                            <?=
                            HtmlTagGeneratorHelper::tag('input', '', [
                                'type'  => 'text',
                                'value' => Bootstrap::getLogFileName(false),
                                'id'    => 'loggingPath',
                            ]);
                            ?>
                            <a href="javascript:void(0)" id="resetLogPath" data-path="<?= GlobalSettingsManager::getLogFileSpecDefault(); ?>">reset to defaults</a>
                            | note, absolute or relative path may be used. Current path points to <em>/wp-admin</em> folder.<br/>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="loggingCustomization">Logging Customization</label></th>
                        <td>
                            <textarea id="loggingCustomization"><?= stripslashes(Yaml::dump( GlobalSettingsManager::getLoggingCustomization())); ?></textarea>

                            <div id="defaultLoggingCustomizations" style="display: none"><?= Yaml::dump(GlobalSettingsManager::getLoggingCustomizationDefault());?></div>

                        <a href="javascript:void(0)" id="resetLoggingCustomization">reset to defaults</a>
                        | note, levels can be debug, info, notice, warning, error, critical, alert, emergency.<br/>
                        </td>
                    </tr>
                    <tr>
                        <th colspan="2" class="center">User Interface Customizations</th>
                    </tr>
                    <tr>
                        <th><label for="loggingPath">Elements per page</label></th>
                        <td>
                            <?=
                            HtmlTagGeneratorHelper::tag('input', '', [
                                'type'  => 'text',
                                'value' => GlobalSettingsManager::getPageSizeRuntime(),
                                'id'    => 'pageSize',
                            ]);
                            ?>
                            <a href="javascript:void(0)" id="resetPageSize" data-default="<?= GlobalSettingsManager::getPageSizeDefault(); ?>">reset to defaults</a>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="<?= GlobalSettingsManager::SMARTLING_FRONTEND_GENERATE_LOCK_IDS ?>"><?= __('Generate lock ids on editing content')?></label></th>
                        <td>
                            <?=
                            HtmlTagGeneratorHelper::tag(
                                'select',
                                HtmlTagGeneratorHelper::renderSelectOptions(
                                    GlobalSettingsManager::isGenerateLockIdsEnabled() ? 1 : 0,
                                    [
                                        0 => 'Disabled',
                                        1 => 'Enabled',
                                    ]),
                                [
                                    'id' => GlobalSettingsManager::SMARTLING_FRONTEND_GENERATE_LOCK_IDS,
                                    'name' => GlobalSettingsManager::SMARTLING_FRONTEND_GENERATE_LOCK_IDS,
                                ]
                            );
                            ?>
                            <br /><a href="javascript:void(0)" id="resetGenerateLockIds" data-default="<?= GlobalSettingsManager::SMARTLING_GENERATE_LOCK_IDS_DEFAULT ?>"><?= __('reset to defaults')?></a>
                            <br /><?= __('Automatically generate smartlingLockId attribute for Gutenberg blocks when saving content')?><br/>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="<?= GlobalSettingsManager::SMARTLING_RELATED_CONTENT_SELECT_STATE ?>">
                                Upload widget send related content for translation selection default state
                            </label></th>
                        <td>
                            <?= HtmlTagGeneratorHelper::tag(
                                'select',
                                HtmlTagGeneratorHelper::renderSelectOptions(
                                    GlobalSettingsManager::getRelatedContentSelectState(),
                                    [
                                        0 => 'No related content',
                                        1 => 'Related content 1 level deep',
                                        2 => 'Related content 2 levels deep',
                                    ]),
                                [
                                    'id'   => GlobalSettingsManager::SMARTLING_RELATED_CONTENT_SELECT_STATE,
                                    'name' => GlobalSettingsManager::SMARTLING_RELATED_CONTENT_SELECT_STATE,
                                ]
                            )
                            ?>
                            <br /><a href="javascript:void(0)" id="resetRelatedContentSelect" data-default="<?= GlobalSettingsManager::SMARTLING_RELATED_CHECKBOX_STATE_DEFAULT ?>">reset to defaults</a>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="enableFilterUI">Enable Fine-Tuning</label></th>
                        <td>
                            <?=
                            HtmlTagGeneratorHelper::tag(
                                'select',
                                HtmlTagGeneratorHelper::renderSelectOptions(
                                    GlobalSettingsManager::getFilterUiVisible(),
                                    [
                                        0 => 'No',
                                        1 => 'Yes',
                                    ]),
                                [
                                    'id'   => 'enableFilterUI',
                                    'name' => 'enableFilterUI',
                                ]
                            );
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th colspan="2" class="center">Other Customizations</th>
                    </tr>
                    <tr>
                        <th><label for="<?= GlobalSettingsManager::SETTING_CRON_LOCK_TTL?>">Cron lock TTL, seconds</label></th>
                        <td>
                            <?=
                            HtmlTagGeneratorHelper::tag('input', '', [
                                'type' => 'number',
                                'value' => GlobalSettingsManager::getCronLockTTL(),
                                'id' => GlobalSettingsManager::SETTING_CRON_LOCK_TTL,
                                'name' => GlobalSettingsManager::SETTING_CRON_LOCK_TTL,
                                'min' => 180,
                                'max' => 600,
                                'step' => 1,
                            ])
                            ?>
                            <a href="javascript:void(0)" id="reset_<?= GlobalSettingsManager::SETTING_CRON_LOCK_TTL?>" data-default="<?= GlobalSettingsManager::SETTING_CRON_LOCK_TTL_DEFAULT?>">reset to default</a>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="<?= GlobalSettingsManager::SETTING_ADD_SLASHES_BEFORE_SAVING_CONTENT?>"><?= __('Add slashes before saving post content')?></label></th>
                        <td>
                            <?=
                            HtmlTagGeneratorHelper::tag(
                                'select',
                                HtmlTagGeneratorHelper::renderSelectOptions(
                                    GlobalSettingsManager::isAddSlashesBeforeSavingPostContent() ? 1 : 0,
                                    [
                                        0 => 'No',
                                        1 => 'Yes',
                                    ]),
                                [
                                    'id'   => GlobalSettingsManager::SETTING_ADD_SLASHES_BEFORE_SAVING_CONTENT,
                                    'name' => GlobalSettingsManager::SETTING_ADD_SLASHES_BEFORE_SAVING_CONTENT,
                                ]
                            )
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="<?= GlobalSettingsManager::SETTING_ADD_SLASHES_BEFORE_SAVING_META?>"><?= __('Add slashes before saving post metadata')?></label></th>
                        <td>
                            <?=
                            HtmlTagGeneratorHelper::tag(
                                'select',
                                HtmlTagGeneratorHelper::renderSelectOptions(
                                    GlobalSettingsManager::isAddSlashesBeforeSavingPostMeta() ? 1 : 0,
                                    [
                                        0 => 'No',
                                        1 => 'Yes',
                                    ]),
                                [
                                    'id'   => GlobalSettingsManager::SETTING_ADD_SLASHES_BEFORE_SAVING_META,
                                    'name' => GlobalSettingsManager::SETTING_ADD_SLASHES_BEFORE_SAVING_META,
                                ]
                            )
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="<?= GlobalSettingsManager::SETTING_TARGET_POST_FIRE_AFTER_HOOKS?>"><?= __('Fire "wp_after_insert_post" hooks after target post creation')?></label></th>
                        <td>
                            <?=
                            HtmlTagGeneratorHelper::tag(
                                'select',
                                HtmlTagGeneratorHelper::renderSelectOptions(
                                    GlobalSettingsManager::isTargetPostFireAfterHooks() ? 1 : 0,
                                    [
                                        0 => 'No',
                                        1 => 'Yes',
                                    ]),
                                [
                                    'id' => GlobalSettingsManager::SETTING_TARGET_POST_FIRE_AFTER_HOOKS,
                                    'name' => GlobalSettingsManager::SETTING_TARGET_POST_FIRE_AFTER_HOOKS,
                                ]
                            )
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="<?= GlobalSettingsManager::SETTING_REMOVE_ACF_PARSE_SAVE_BLOCKS_FILTER?>"><?= __('Remove ACF parse save blocks filter')?></label></th>
                        <td>
                            <?=
                            HtmlTagGeneratorHelper::tag(
                                'select',
                                HtmlTagGeneratorHelper::renderSelectOptions(
                                    GlobalSettingsManager::isRemoveAcfParseSaveBlocksFilter() ? 1 : 0,
                                    [
                                        0 => 'No',
                                        1 => 'Yes',
                                    ]),
                                [
                                    'id' => GlobalSettingsManager::SETTING_REMOVE_ACF_PARSE_SAVE_BLOCKS_FILTER,
                                    'name' => GlobalSettingsManager::SETTING_REMOVE_ACF_PARSE_SAVE_BLOCKS_FILTER,
                                ]
                            )
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="<?= GlobalSettingsManager::SETTING_CUSTOM_DIRECTIVES?>"><a href="https://help.smartling.com/hc/en-us/articles/360008000893-XML#directives"><?= __('Custom directives')?></a><?= __('. The connector will wrap each line from this text area into inline directives') ?><pre>&lt;!-- %%line%% --&gt;</pre><br><?= __('Invalid directives WILL BREAK PROCESSING.')?></label></th>
                        <td>
                            <textarea id="<?= GlobalSettingsManager::SETTING_CUSTOM_DIRECTIVES?>"><?= GlobalSettingsManager::getCustomDirectives()?></textarea>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="2" class="center">
                            <a class="button action saveExpertSkip"
                               actionUrl="<?= admin_url('admin-ajax.php') ?>?action=smartling_expert_global_settings_update" href="javascript:void(0)">Apply changes</a>
                        </td>
                    </tr>
                </table>
            </div>
        </div>
    </ul>
    </p>
</div>
