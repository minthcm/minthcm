import { useBean } from '@/composables/useBean'

export interface ParentParticipant {
    module: 'Candidates' | 'Users'
    id: string
    link: 'candidates' | 'users'
}

/**
 * Returns the default participant for a new meeting/call created from a Candidature:
 * the Candidate (parent Candidates) or the employee as a user (parent Employees).
 */
export async function resolveParentParticipant(bean: ReturnType<typeof useBean>): Promise<ParentParticipant | null> {
    const parentType = bean.fields?.parent_type?.model
    const parentId = bean.fields?.parent_id?.model
    if (parentType !== 'Candidatures' || !parentId) {
        return null
    }

    let attributes
    try {
        const candidature = await useBean('Candidatures', String(parentId)).init()
        attributes = candidature?.data?.attributes
    } catch {
        // no access to the Candidature — the scheduler starts without a default participant
        return null
    }
    if (!attributes?.parent_id) {
        return null
    }
    switch (attributes.parent_type) {
        case 'Candidates':
            return { module: 'Candidates', id: attributes.parent_id, link: 'candidates' }
        case 'Employees':
            return { module: 'Users', id: attributes.parent_id, link: 'users' }
        default:
            return null
    }
}
