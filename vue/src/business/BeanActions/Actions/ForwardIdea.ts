import { BeanAction } from '../BeanAction'
import { usePopupsStore } from '@/store/popups'
import { useLanguagesStore } from '@/store/languages'
import ForwardIdeaPopup from '@/components/Popups/ForwardIdeaPopup.vue'

export class ForwardIdea extends BeanAction {
    public static readonly TITLE = 'LBL_FORWARD'
    public static readonly ICON = 'mdi-share'
    // Who may forward is decided on the server (IdeasAvailableActionsManager → can_forward);
    // the decision maker does not need edit access to the idea.
    public static readonly ACL = ['view']

    public isAvailable(): boolean {
        return super.isAvailable() && !!this.bean.id && this.bean.attributes?.can_forward === true
    }

    public async execute() {
        usePopupsStore().showPopup({
            title: useLanguagesStore().label('LBL_FORWARD_IDEA_TITLE', this.bean.module),
            icon: 'mdi-share',
            component: ForwardIdeaPopup,
            data: {
                bean: this.bean,
            },
        })
        return true
    }
}
