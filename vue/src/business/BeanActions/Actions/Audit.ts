import { BeanAction } from '../BeanAction'
import MintPopupAudit from '@/components/MintPopups/MintPopupAudit.vue'
import { useLanguagesStore } from '@/store/languages'
import { useModulesStore } from '@/store/modules'
import { usePopupsStore } from '@/store/popups'

export class Audit extends BeanAction {
    public static readonly TITLE = 'LNK_VIEW_CHANGE_LOG'
    public static readonly ICON = 'mdi-history'
    public static readonly ACL = ['view']

    public isAvailable(): boolean {
        if (!super.isAvailable()) {
            return false
        }
        // Only an explicit `false` hides the action (init data cached before the flag existed has none).
        return useModulesStore().modules[this.bean.module]?.audited !== false
    }

    public async execute() {
        const languages = useLanguagesStore()
        await languages.fetchModuleLanguage('Audit')
        usePopupsStore().showPopup({
            title: languages.label('LBL_CHANGE_LOG', 'Audit'),
            icon: Audit.ICON,
            component: MintPopupAudit,
            data: { module: this.bean.module, id: this.bean.id },
        })
        return true
    }
}
