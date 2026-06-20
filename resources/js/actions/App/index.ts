import Admin from './Admin'
import Private from './Private'
import Public from './Public'

const App = {
    Admin: Object.assign(Admin, Admin),
    Private: Object.assign(Private, Private),
    Public: Object.assign(Public, Public),
}

export default App