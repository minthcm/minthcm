import { BeanAction } from '../BeanAction'
import { usePopupsStore } from '@/store/popups'
import { useLanguagesStore } from '@/store/languages'

export class CloseTraining extends BeanAction {
    public static readonly TITLE = 'LBL_CLOSE_TRAINING_BUTTON'
    public static readonly ICON = 'mdi-close-circle'
    public static readonly ACL = ['edit']

    public isAvailable(): boolean {
        return (
            super.isAvailable() &&
            ['Trainings'].includes(this.bean.module) &&
            !['held'].includes(this.bean.attributes.status)
        )
    }

    public async execute() {
        if (!(await usePopupsStore().confirm(useLanguagesStore().label('LBL_CLOSE_TRAINING_CONFIRM')))) {
            return false
        }
        this.bean.updateFields({
            status: 'held',
        })

        const successfulSave = await this.bean.save()
        if (!successfulSave.status) {
            console.error(this.bean.validationError.value)
            return false
        }

        return true
    }
}
