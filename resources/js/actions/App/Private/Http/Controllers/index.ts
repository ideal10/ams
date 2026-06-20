import Api from './Api'
import Treasury from './Treasury'

const Controllers = {
    Api: Object.assign(Api, Api),
    Treasury: Object.assign(Treasury, Treasury),
}

export default Controllers