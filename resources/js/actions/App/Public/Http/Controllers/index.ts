import Page from './Page'
import Auth from './Auth'

const Controllers = {
    Page: Object.assign(Page, Page),
    Auth: Object.assign(Auth, Auth),
}

export default Controllers